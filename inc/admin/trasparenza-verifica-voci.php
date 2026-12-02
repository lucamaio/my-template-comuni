<?php
/** Read-only lookup for existing Transparency categories. */
if (!defined('ABSPATH')) { exit; }

/** Pure comparison for the read-only category lookup, including hidden terms. */
function dci_at_lookup_normalize($value) {
    $value = str_replace(['’', '‘'], "'", remove_accents((string) $value));
    $value = preg_replace('/\s*>\s*/u', ' > ', $value);
    $value = preg_replace('/\s+/u', ' ', (string) $value);
    $value = trim((string) $value);
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

function dci_at_lookup_matches($terms, $needle) {
    $needle = dci_at_lookup_normalize($needle);
    if ($needle === '') { return []; }
    $map = [];
    foreach ((array) $terms as $term) {
        if ($term instanceof WP_Term && $term->taxonomy === 'tipi_cat_amm_trasp') {
            $map[(int) $term->term_id] = $term;
        }
    }
    $matches = [];
    foreach ($map as $id => $term) {
        $parts = [];
        $seen = [];
        $parent = $id;
        while ($parent && isset($map[$parent]) && !isset($seen[$parent])) {
            $seen[$parent] = true;
            array_unshift($parts, $map[$parent]->name);
            $parent = (int) $map[$parent]->parent;
        }
        $path = implode(' > ', $parts);
        $name = dci_at_lookup_normalize($term->name);
        $slug = dci_at_lookup_normalize($term->slug);
        $path_key = dci_at_lookup_normalize($path);
        $exact = in_array($needle, [$name, $slug, $path_key], true);
        if (!$exact && strpos($name, $needle) === false && strpos($slug, $needle) === false
            && (strpos($needle, '>') === false || strpos($path_key, $needle) === false)) {
            continue;
        }
        $matches[] = ['term'=>$term, 'path'=>$path, 'exact'=>$exact];
    }
    usort($matches, static function ($a, $b) {
        return ((int) $b['exact'] <=> (int) $a['exact'])
            ?: strcmp(dci_at_lookup_normalize($a['path']), dci_at_lookup_normalize($b['path']))
            ?: ((int) $a['term']->term_id <=> (int) $b['term']->term_id);
    });
    if (strpos($needle, '>') !== false) {
        $exact_paths = array_values(array_filter($matches, static function ($match) { return $match['exact']; }));
        if ($exact_paths) { return $exact_paths; }
    }
    return $matches;
}

/** Read-only. The taxonomy screen filters must not hide a matching category. */
function dci_at_lookup_all_terms() {
    $callback = 'dci_filter_tipi_cat_amm_trasp_admin_terms';
    $priority = has_filter('terms_clauses', $callback);
    if ($priority !== false) { remove_filter('terms_clauses', $callback, $priority); }
    try {
        return get_terms(['taxonomy'=>'tipi_cat_amm_trasp', 'hide_empty'=>false]);
    } finally {
        if ($priority !== false) { add_filter('terms_clauses', $callback, $priority, 3); }
    }
}

function dci_at_render_existing_term_lookup() {
    $taxonomy = get_taxonomy('tipi_cat_amm_trasp');
    if (!$taxonomy || !current_user_can($taxonomy->cap->manage_terms)) { return; }
    $value = isset($_GET['dci_at_lookup']) && is_string($_GET['dci_at_lookup'])
        ? sanitize_text_field(wp_unslash($_GET['dci_at_lookup'])) : '';
    $value = function_exists('mb_substr') ? mb_substr($value, 0, 180, 'UTF-8') : substr($value, 0, 180);
    $submitted = trim($value) !== '';
    $terms = $submitted ? dci_at_lookup_all_terms() : [];
    $matches = $submitted && !is_wp_error($terms) ? dci_at_lookup_matches($terms, $value) : [];
    $exact_count = count(array_filter($matches, static function ($match) { return $match['exact']; }));
    ?>
    <details class="dci-at-term-maintenance"<?php if ($submitted) { echo ' open'; } ?>>
        <summary><?php esc_html_e('Verifica esistenza voce', 'design_comuni_italia'); ?></summary>
        <form method="get" action="<?php echo esc_url(admin_url('edit-tags.php')); ?>">
            <input type="hidden" name="taxonomy" value="tipi_cat_amm_trasp">
            <input type="hidden" name="post_type" value="elemento_trasparenza">
            <label for="dci-at-lookup"><?php esc_html_e('Nome, slug o percorso della categoria', 'design_comuni_italia'); ?></label>
            <input type="search" id="dci-at-lookup" name="dci_at_lookup" maxlength="180" required value="<?php echo esc_attr($value); ?>" placeholder="<?php esc_attr_e('Es. PIAO', 'design_comuni_italia'); ?>">
            <button type="submit" class="button button-primary"><?php esc_html_e('Verifica', 'design_comuni_italia'); ?></button>
        </form>
        <p class="description"><?php esc_html_e('Controlla anche le voci nascoste e vuote. Non crea, modifica o elimina alcuna categoria.', 'design_comuni_italia'); ?></p>
        <?php if ($submitted) { ?>
            <div role="status" aria-live="polite">
                <?php if (is_wp_error($terms)) { ?>
                    <p><?php esc_html_e('Verifica non disponibile. Riprova.', 'design_comuni_italia'); ?></p>
                <?php } elseif (!$matches) { ?>
                    <p><strong><?php esc_html_e('Nessuna voce corrispondente trovata.', 'design_comuni_italia'); ?></strong></p>
                <?php } else { ?>
                    <p><strong><?php echo esc_html(sprintf(__('Corrispondenze esatte: %1$d · Voci trovate: %2$d', 'design_comuni_italia'), $exact_count, count($matches))); ?></strong></p>
                    <ul>
                    <?php foreach (array_slice($matches, 0, 50) as $match) {
                        $term = $match['term'];
                        $id = (int) $term->term_id;
                        $visible = (string) get_term_meta($id, 'visualizza_elemento', true) !== '0';
                        $edit = get_edit_term_link($id, 'tipi_cat_amm_trasp', 'elemento_trasparenza');
                        $link = get_term_link($term);
                        ?>
                        <li>
                            <strong><?php echo esc_html($match['path']); ?></strong>
                            · <?php echo esc_html($match['exact'] ? __('Esatta', 'design_comuni_italia') : __('Simile', 'design_comuni_italia')); ?>
                            · <?php echo esc_html($visible ? __('Visibile', 'design_comuni_italia') : __('Nascosta', 'design_comuni_italia')); ?>
                            · ID <?php echo esc_html($id); ?>
                            <?php if ($edit) { ?> · <a href="<?php echo esc_url($edit); ?>"><?php esc_html_e('Modifica', 'design_comuni_italia'); ?></a><?php } ?>
                            <?php if (!is_wp_error($link) && $link) { ?> · <a href="<?php echo esc_url($link); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Apri voce', 'design_comuni_italia'); ?></a><?php } ?>
                        </li>
                    <?php } ?>
                    </ul>
                    <?php if (count($matches) > 50) { ?><p><?php esc_html_e('Mostrate le prime 50 voci. Affina la ricerca per restringere i risultati.', 'design_comuni_italia'); ?></p><?php } ?>
                <?php } ?>
            </div>
        <?php } ?>
    </details>
    <?php
}
