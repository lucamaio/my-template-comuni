<?php
/**
 * Comandi contestuali per l'Amministrazione Trasparente.
 *
 * Il modulo aggiunge un livello di interfaccia alle schermate WordPress gia'
 * esistenti. Non registra nuovi CPT, non modifica slug o metadati storici e non
 * esegue migrazioni: i contenuti creati fuori dal percorso contestuale
 * continuano quindi a essere gestiti esattamente come prima.
 *
 * @package Design_Comuni_Italia
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Restituisce la struttura base usata quando una sezione non e' valida.
 *
 * @return array<string,mixed> Risultato vuoto del resolver.
 */
function dci_at_contextual_empty_resolution()
{
    return array(
        'mode'          => 'invalid',
        'term'          => null,
        'post_type'     => '',
        'registered'    => false,
        'external_url'  => '',
        'section_value' => '',
    );
}

/**
 * Normalizza un nome di sezione per confrontarlo con le etichette esistenti.
 *
 * @param string $value Nome o etichetta della sezione.
 * @return string Valore normalizzato.
 */
function dci_at_contextual_normalize_section_name($value)
{
    $value = html_entity_decode(wp_strip_all_tags((string) $value), ENT_QUOTES, 'UTF-8');

    return sanitize_title(remove_accents($value));
}

/**
 * Indica le sezioni politiche interne alimentate da una procedura composita.
 * Queste pagine aggregano strutture, persone e incarichi e non devono proporre
 * le scorciatoie generiche di creazione o gestione degli elementi.
 *
 * @param array<string,mixed> $resolution Risultato del resolver.
 * @return bool Esito del controllo.
 */
function dci_at_contextual_has_complex_political_workflow($resolution)
{
    if (
        !is_array($resolution)
        || 'external' === ($resolution['mode'] ?? '')
        || empty($resolution['term'])
        || !$resolution['term'] instanceof WP_Term
        || !function_exists('dci_trasparenza_internal_custom_sections_enabled')
        || !dci_trasparenza_internal_custom_sections_enabled()
    ) {
        return false;
    }

    $term = $resolution['term'];
    $section_name = dci_at_contextual_normalize_section_name($term->name);

    return in_array(
        $section_name,
        array('il-sindaco', 'giunta-comunale', 'consiglio-comunale'),
        true
    ) && dci_at_is_mapped_section($term);
}

/**
 * Determina il valore del campo sezione per un incarico dirigenziale.
 *
 * La funzione riusa le opzioni gia' dichiarate dal CPT. In questo modo i valori
 * `vertice`, `dirigenti` e `cessati` non vengono ridefiniti in una seconda configurazione.
 *
 * @param WP_Term $term Termine di provenienza.
 * @return string Valore del campo esistente oppure stringa vuota.
 */
function dci_at_contextual_get_manager_section_value($term)
{
    if (!function_exists('dci_incarico_dirigenziale_sections')) {
        return '';
    }

    $term_name = dci_at_contextual_normalize_section_name($term->name);

    foreach (dci_incarico_dirigenziale_sections() as $value => $label) {
        if ($term_name === dci_at_contextual_normalize_section_name($label)) {
            return sanitize_key($value);
        }
    }

    return '';
}

/**
 * Risolve la modalita' di gestione di una sezione Trasparenza.
 *
 * La priorita' e' intenzionalmente rigida: prima un `term_url` HTTP(S) valido,
 * poi una tipologia dedicata abilitata dalla configurazione esistente e infine
 * il CPT storico `elemento_trasparenza`. La funzione non modifica il termine e
 * non crea associazioni retroattive.
 *
 * @param WP_Term|int $term Termine o relativo ID.
 * @return array<string,mixed> Modalita', termine, CPT e dati contestuali.
 */
function dci_at_contextual_resolve_section($term)
{
    $resolution = dci_at_contextual_empty_resolution();

    if (!$term instanceof WP_Term) {
        $term_id = absint($term);
        $term = $term_id > 0 ? get_term($term_id, 'tipi_cat_amm_trasp') : null;
    }

    if (
        !$term instanceof WP_Term
        || is_wp_error($term)
        || 'tipi_cat_amm_trasp' !== $term->taxonomy
    ) {
        return $resolution;
    }

    $resolution['term'] = $term;
    $term_url = trim((string) get_term_meta($term->term_id, 'term_url', true));
    $external_url = $term_url !== ''
        ? esc_url_raw($term_url, array('http', 'https'))
        : '';

    if ($external_url !== '' && wp_http_validate_url($external_url)) {
        $resolution['mode'] = 'external';
        $resolution['external_url'] = $external_url;

        return $resolution;
    }

    $custom_types = function_exists('dci_elemento_trasparenza_get_custom_type_terms')
        ? dci_elemento_trasparenza_get_custom_type_terms()
        : array();

    if (isset($custom_types[$term->name]) && dci_at_is_mapped_section($term)) {
        $post_type = isset($custom_types[$term->name]['post_type'])
            ? sanitize_key($custom_types[$term->name]['post_type'])
            : '';

        $resolution['mode'] = 'dedicated';
        $resolution['post_type'] = $post_type;
        $resolution['registered'] = $post_type !== '' && post_type_exists($post_type);

        if ('incarico_dirig' === $post_type) {
            $resolution['section_value'] = dci_at_contextual_get_manager_section_value($term);
        }

        return $resolution;
    }

    $resolution['mode'] = 'standard';
    $resolution['post_type'] = 'elemento_trasparenza';
    $resolution['registered'] = post_type_exists('elemento_trasparenza');

    return $resolution;
}

/**
 * Recupera una capability dichiarata dall'oggetto del post type.
 *
 * @param string $post_type CPT da controllare.
 * @param string $operation Nome della proprieta' capability richiesta.
 * @return string Capability oppure stringa vuota.
 */
function dci_at_contextual_get_post_type_capability($post_type, $operation)
{
    $post_type = sanitize_key($post_type);
    $operation = sanitize_key($operation);
    $post_type_object = get_post_type_object($post_type);

    if (
        !$post_type_object
        || !isset($post_type_object->cap->{$operation})
        || !is_string($post_type_object->cap->{$operation})
    ) {
        return '';
    }

    return $post_type_object->cap->{$operation};
}

/**
 * Verifica una capability del CPT senza ricorrere a permessi hard-coded.
 *
 * @param string $post_type CPT da controllare.
 * @param string $operation Proprieta' di `$post_type_object->cap`.
 * @return bool Esito del controllo.
 */
function dci_at_contextual_user_can_post_type($post_type, $operation)
{
    $capability = dci_at_contextual_get_post_type_capability($post_type, $operation);

    return $capability !== '' && current_user_can($capability);
}

/**
 * Verifica la capability della tassonomia richiesta.
 *
 * @param string $operation Proprieta' di `$taxonomy_object->cap`.
 * @return bool Esito del controllo.
 */
function dci_at_contextual_user_can_taxonomy($operation)
{
    $taxonomy_object = get_taxonomy('tipi_cat_amm_trasp');
    $operation = sanitize_key($operation);

    return $taxonomy_object
        && isset($taxonomy_object->cap->{$operation})
        && is_string($taxonomy_object->cap->{$operation})
        && current_user_can($taxonomy_object->cap->{$operation});
}

/**
 * Verifica esclusivamente il permesso di associare termini gia' esistenti.
 *
 * Gli operatori editoriali non devono gestire l'alberatura della Trasparenza:
 * questa funzione usa soltanto `assign_terms` e non considera mai come fallback
 * `manage_terms`, `edit_terms` o `delete_terms`.
 *
 * @return bool True se l'utente puo' associare una sezione esistente.
 */
function dci_at_contextual_user_can_assign_existing_terms()
{
    return dci_at_contextual_user_can_taxonomy('assign_terms');
}

/**
 * Verifica il permesso strutturale necessario per modificare una sezione.
 *
 * Il controllo e' separato dalla pubblicazione affinche' collegamenti come
 * "Modifica collegamento" o futuri comandi "Configura sezione" non diventino
 * visibili agli operatori che possiedono soltanto `assign_terms`.
 *
 * @return bool True se l'utente puo' modificare i termini della tassonomia.
 */
function dci_at_contextual_user_can_edit_taxonomy_structure()
{
    return dci_at_contextual_user_can_taxonomy('edit_terms');
}

/**
 * Controlla che una categoria standard sia disponibile nel campo CMB2 corrente.
 *
 * Il riuso della funzione esistente mantiene coerenti visibilita', URL esterni,
 * esclusioni per ruolo e tipologie dedicate.
 *
 * @param int $term_id ID del termine.
 * @return bool True se il termine puo' essere usato per un nuovo elemento.
 */
function dci_at_contextual_standard_term_is_available($term_id)
{
    $term_id = absint($term_id);

    if ($term_id <= 0) {
        return false;
    }

    if (!function_exists('dci_elemento_trasparenza_get_excluded_term_ids_for_new_items')) {
        return true;
    }

    return !in_array(
        $term_id,
        array_map('absint', dci_elemento_trasparenza_get_excluded_term_ids_for_new_items()),
        true
    );
}

/**
 * Verifica se l'utente puo' creare un contenuto per la risoluzione indicata.
 *
 * @param array<string,mixed> $resolution Risultato del resolver.
 * @return bool Esito del controllo.
 */
function dci_at_contextual_user_can_create($resolution)
{
    if (
        dci_at_contextual_has_complex_political_workflow($resolution)
        || empty($resolution['registered'])
        || empty($resolution['post_type'])
        || !in_array($resolution['mode'], array('standard', 'dedicated'), true)
        || !dci_at_contextual_user_can_post_type($resolution['post_type'], 'create_posts')
    ) {
        return false;
    }

    if ('standard' === $resolution['mode']) {
        return dci_at_contextual_user_can_assign_existing_terms()
            && dci_at_contextual_standard_term_is_available($resolution['term']->term_id);
    }

    if ('incarico_dirig' === $resolution['post_type']) {
        return in_array($resolution['section_value'], array('vertice', 'dirigenti', 'cessati'), true);
    }

    return true;
}

/**
 * Genera l'URL per una nuova scheda WordPress contestuale.
 *
 * @param array<string,mixed> $resolution Risultato del resolver.
 * @return string URL amministrativo oppure stringa vuota.
 */
function dci_at_contextual_get_create_url($resolution)
{
    if (!dci_at_contextual_user_can_create($resolution)) {
        return '';
    }

    return add_query_arg(
        array(
            'post_type'   => sanitize_key($resolution['post_type']),
            'dci_at_term' => absint($resolution['term']->term_id),
        ),
        admin_url('post-new.php')
    );
}

/**
 * Genera l'URL dell'elenco amministrativo relativo alla categoria.
 *
 * Per gli Elementi Trasparenza usa il query var nativo della tassonomia. Per
 * gli incarichi dirigenziali conserva anche il termine contestuale, che viene
 * trasformato in un filtro sul meta gia' esistente.
 *
 * @param array<string,mixed> $resolution Risultato del resolver.
 * @return string URL amministrativo oppure stringa vuota.
 */
function dci_at_contextual_get_manage_url($resolution)
{
    if (
        dci_at_contextual_has_complex_political_workflow($resolution)
        || empty($resolution['registered'])
        || empty($resolution['post_type'])
        || !in_array($resolution['mode'], array('standard', 'dedicated'), true)
        || !dci_at_contextual_user_can_post_type($resolution['post_type'], 'edit_posts')
    ) {
        return '';
    }

    $query_args = array(
        'post_type'   => sanitize_key($resolution['post_type']),
        'dci_at_term' => absint($resolution['term']->term_id),
    );

    return add_query_arg($query_args, admin_url('edit.php'));
}

/** Conserva la compatibilità con i collegamenti precedenti basati sullo slug. */
function dci_at_admin_list_term_id() {
    if (isset($_GET['dci_at_term'])) {
        return is_scalar($_GET['dci_at_term']) ? absint($_GET['dci_at_term']) : 0;
    }

    $slug = $_GET['tipi_cat_amm_trasp'] ?? '';
    $term = is_string($slug) && $slug !== '' ? get_term_by('slug', wp_unslash($slug), 'tipi_cat_amm_trasp') : null;
    return $term instanceof WP_Term ? (int) $term->term_id : 0;
}

/**
 * Ordina alfabeticamente i fratelli e visita ogni ramo prima del successivo.
 * Tutte le categorie restano selezionabili, incluse quelle di primo livello.
 */
function dci_at_get_admin_category_tree($terms) {
    $by_id = [];
    $children = [];
    $entries = [];
    $visited = [];

    foreach ($terms as $term) {
        $by_id[(int) $term->term_id] = $term;
    }

    foreach ($by_id as $id => $term) {
        $parent = (int) $term->parent;
        if ($parent === $id || !isset($by_id[$parent])) {
            $parent = 0;
        }
        $children[$parent][] = $term;
    }

    $compare = static function ($a, $b) {
        $order = strnatcasecmp(remove_accents($a->name), remove_accents($b->name));
        return $order !== 0 ? $order : ((int) $a->term_id <=> (int) $b->term_id);
    };
    foreach ($children as &$siblings) {
        usort($siblings, $compare);
    }
    unset($siblings);

    $visit = static function ($term, $level, $parents) use (&$visit, &$entries, &$visited, $children) {
        $id = (int) $term->term_id;
        if (isset($visited[$id])) {
            return;
        }
        $visited[$id] = true;
        $path = array_merge($parents, [$term->name]);
        $entries[] = [
            'id'    => $id,
            'name'  => $term->name,
            'level' => $level,
            'path'  => implode(' › ', $path),
        ];
        foreach ($children[$id] ?? [] as $child) {
            $visit($child, $level + 1, $path);
        }
    };

    foreach ($children[0] ?? [] as $root) {
        $visit($root, 1, []);
    }

    // Evita di perdere termini anche in presenza di una gerarchia anomala.
    $remaining = array_values($by_id);
    usort($remaining, $compare);
    foreach ($remaining as $term) {
        $visit($term, 1, []);
    }
    return $entries;
}

add_action('restrict_manage_posts', 'dci_at_render_admin_category_filter', 10, 2);
function dci_at_render_admin_category_filter($post_type, $which) {
    if ($post_type !== 'elemento_trasparenza' || $which !== 'top') {
        return;
    }

    $terms = get_terms(['taxonomy' => 'tipi_cat_amm_trasp', 'hide_empty' => false, 'orderby' => 'name']);
    if (is_wp_error($terms)) {
        return;
    }

    $selected = dci_at_admin_list_term_id();
    $entries = dci_at_get_admin_category_tree($terms);
    $term_map = [];
    $custom_types = function_exists('dci_elemento_trasparenza_get_custom_type_terms')
        ? dci_elemento_trasparenza_get_custom_type_terms() : [];
    $automatic_sections = function_exists('dci_trasparenza_internal_custom_sections_enabled')
        && dci_trasparenza_internal_custom_sections_enabled();
    $political_slugs = ['il-sindaco', 'sindaco', 'giunta-comunale', 'consiglio-comunale'];
    $parent_ids = [];
    foreach ($terms as $term) {
        $term_map[(int) $term->term_id] = $term;
        $parent_ids[(int) $term->parent] = true;
    }
    update_termmeta_cache(array_keys($term_map));
    ?>
    <label for="dci-at-list-term" class="screen-reader-text"><?php esc_html_e('Filtra per categoria Trasparenza', 'design_comuni_italia'); ?></label>
    <select id="dci-at-list-term" name="dci_at_term">
        <option value="0" <?php selected($selected, 0); ?>><?php esc_html_e('Tutte le categorie Trasparenza', 'design_comuni_italia'); ?></option>
        <?php foreach ($entries as $entry) {
            $level = $entry['level'];
            $term = $term_map[$entry['id']];
            $visibility = (string) get_term_meta($entry['id'], 'visualizza_elemento', true);
            // Stessa convenzione della colonna Visibilità della tassonomia.
            $hidden = !in_array($visibility, ['', '1'], true);
            $external = trim((string) get_term_meta($entry['id'], 'term_url', true)) !== '';
            $political = $automatic_sections && (
                in_array($term->slug, $political_slugs, true)
                || in_array(sanitize_title($term->name), $political_slugs, true)
            );
            $custom = (isset($custom_types[$term->name]) || $political)
                && function_exists('dci_at_is_mapped_section') && dci_at_is_mapped_section($term);

            $classes = ['dci-at-filter-level--' . min($level, 5)];
            $states = [];
            if ($hidden) {
                $classes[] = 'is-hidden-category';
                $states['hidden'] = __('Nascosta', 'design_comuni_italia');
            }
            if ($custom) {
                $classes[] = 'is-custom-category';
                $states['custom'] = __('Personalizzata', 'design_comuni_italia');
            }
            if ($external) {
                $classes[] = 'has-external-link';
                $states['external'] = __('Collegamento esterno', 'design_comuni_italia');
            }
            $suffix = $states ? ' — ' . implode(', ', $states) : '';
            $label = str_repeat("\u{00A0}", 4 * ($level - 1)) . $entry['name'] . $suffix;
            ?>
            <option class="<?php echo esc_attr(implode(' ', $classes)); ?>"
                data-level="<?php echo esc_attr($level); ?>"
                data-name="<?php echo esc_attr($entry['name']); ?>"
                data-path="<?php echo esc_attr($entry['path']); ?>"
                data-branch="<?php echo isset($parent_ids[$entry['id']]) ? '1' : '0'; ?>"
                data-hidden="<?php echo esc_attr($states['hidden'] ?? ''); ?>"
                data-custom="<?php echo esc_attr($states['custom'] ?? ''); ?>"
                data-external="<?php echo esc_attr($states['external'] ?? ''); ?>"
                title="<?php echo esc_attr($entry['path'] . $suffix); ?>"
                value="<?php echo esc_attr($entry['id']); ?>" <?php selected($selected, $entry['id']); ?>><?php echo esc_html($label); ?></option>
        <?php } ?>
    </select>
    <?php
}

/**
 * Riutilizza Select2 già incluso nel tema per rendere affidabili i rientri
 * e il grassetto. Il select nativo rimane operativo senza JavaScript.
 */
function dci_at_enqueue_admin_category_filter($hook_suffix) {
    $screen = get_current_screen();
    if ($hook_suffix !== 'edit.php' || !$screen || $screen->post_type !== 'elemento_trasparenza') {
        return;
    }

    $assets = get_template_directory_uri() . '/inc/lib/cmb-field-select2-master';
    wp_enqueue_style('pw-select2', $assets . '/css/select2.min.css', [], '4.0.3');
    wp_enqueue_script('pw-select2', $assets . '/js/select2.min.js', ['jquery'], '4.0.3', true);

    wp_add_inline_script('pw-select2', <<<'JS'
jQuery(function ($) {
    var $filter = $('#dci-at-list-term');
    if (!$filter.length || !$.fn.select2 || $filter.data('select2')) {
        return;
    }

    // Sottoinsieme delle icone SVG Bootstrap Italia già presenti in
    // template-parts/common/sprites.php. Nessuna libreria aggiuntiva o CDN.
    var iconPaths = {
        "filter": [
            "M4 12c.1.5-.3.9-.8 1H3c-.6 0-1-.4-1-1s.4-1 1-1c.5-.1.9.3 1 .8v.2zM3 4.5c-.5-.1-.9.3-1 .8v.2c-.1.5.3.9.8 1H3c.5.1.9-.3 1-.8v-.2c.1-.5-.3-.9-.8-1H3zm0 13c-.6 0-1 .4-1 1s.4 1 1 1 1-.4 1-1-.4-1-1-1zM6 5v1h16V5H6zm0 7.5h16v-1H6v1zM6 19h16v-1H6v1z"
        ],
        "root": [
            "M21 2H3v4h1v16h16V6h1V2zm-2 19H5V6h14v15zm1-16H4V3h16v2z",
            "M8 8h8v1H8z"
        ],
        "branch": [
            "M20 6h-8l-2-2H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2zm1 12c.1.5-.3.9-.8 1H4c-.5.1-.9-.3-1-.8V6c-.1-.5.3-.9.8-1h5.8l1.7 1.7.3.3H20c.5-.1.9.3 1 .8V18zM4 8h16v1H4V8z"
        ],
        "leaf": [
            "M14.7 2H6.5C5.7 2 5 2.7 5 3.5v17c0 .8.7 1.5 1.5 1.5h11c.8 0 1.5-.7 1.5-1.5V6.3L14.7 2zm.3 1.7L17.3 6h-1.8c-.3 0-.5-.2-.5-.5V3.7zM17.5 21h-11c-.3 0-.5-.2-.5-.5v-17c0-.3.2-.5.5-.5H14v2.5c0 .8.7 1.5 1.5 1.5H18v13.5c0 .3-.2.5-.5.5zM8 9h8v1H8V9zm0 2h8v1H8v-1zm0 2h4v1H8v-1z"
        ],
        "hidden": [
            "M15 12c0-.7-.3-1.4-.7-1.9l.4-1.1c.8.8 1.3 1.9 1.3 3 0 2.2-1.7 3.9-3.9 4l.4-1.1c1.4-.2 2.5-1.4 2.5-2.9zM3.1 12C4.8 8.6 8.2 6.5 12 6.5h.4l.4-.9H12c-4.1 0-7.9 2.3-9.8 6L2 12l.2.5c1.3 2.5 3.5 4.4 6.1 5.3l.3-.9C6.2 16 4.2 14.3 3.1 12zm18.7-.5c-1.3-2.5-3.5-4.4-6.1-5.3l-.3.9c2.4.9 4.4 2.6 5.5 4.9a9.88 9.88 0 01-8.9 5.5h-.4l-.4.9h.8c4.1 0 7.9-2.3 9.8-6l.2-.4-.2-.5zM11.5 9.1l.4-1.1C9.7 8.1 8 9.8 8 12c0 1.1.5 2.2 1.3 3l.4-1.1c-.4-.5-.7-1.2-.7-1.9 0-1.5 1.1-2.7 2.5-2.9zm3.1-5.7L8.5 20.3l.9.3 6.1-16.9-.9-.3z"
        ],
        "custom": [
            "M12 7.5c-2.5 0-4.5 2-4.5 4.5s2 4.5 4.5 4.5 4.5-2 4.5-4.5-2-4.5-4.5-4.5zm0 8c-1.9 0-3.5-1.6-3.5-3.5s1.6-3.5 3.5-3.5 3.5 1.6 3.5 3.5-1.6 3.5-3.5 3.5zm9.8-1.6c.1-.6.2-1.3.2-1.9 0-.6-.1-1.3-.2-1.9l-2.1-.3c-.2-.6-.4-1.2-.7-1.7l1.3-1.7c-.7-1.1-1.6-2-2.7-2.7L15.9 5l-1.7-.7-.3-2.1L12 2l-1.9.2-.3 2.1-1.7.7-1.7-1.3c-1.1.7-2 1.6-2.7 2.7L5 8.1c-.3.5-.5 1.1-.7 1.7l-2.1.3c-.1.6-.2 1.3-.2 1.9 0 .6.1 1.3.2 1.9l2.1.3c.2.6.4 1.2.7 1.7l-1.3 1.7c.7 1.1 1.6 2 2.7 2.7L8.1 19l1.7.7.3 2.1 1.9.2 1.9-.2.3-2.1 1.7-.7 1.7 1.3c1.1-.7 2-1.6 2.7-2.7L19 15.9c.3-.5.5-1.1.7-1.7l2.1-.3zm-2.9-.7l-.2.7c-.1.5-.3 1-.6 1.5l-.3.6.4.5.8 1.1c-.4.5-.9 1-1.4 1.4l-1.1-.8-.5-.4-.6.3c-.5.3-1 .5-1.5.6l-.7.2v.7l-.2 1.3h-2l-.2-1.3v-.7l-.7-.2c-.5-.1-1-.3-1.5-.6l-.6-.3-.5.4-1.1.8c-.5-.4-1-.9-1.4-1.4l.8-1.1.4-.5-.3-.6c-.3-.5-.5-1-.6-1.5l-.2-.7h-.7L3.1 13c-.1-.3-.1-.7-.1-1 0-.3 0-.7.1-1l1.3-.2h.7l.2-.7c.1-.5.3-1 .6-1.5l.3-.6-.4-.5L5 6.4 6.4 5l1.1.8.5.4.6-.3c.5-.3 1-.5 1.5-.6l.7-.2v-.7l.2-1.3h2l.2 1.3v.7l.7.2c.5.1 1 .3 1.5.6l.6.3.5-.4 1.1-.8c.5.4 1 .9 1.4 1.4l-.8 1.1-.4.5.3.6c.3.5.5 1 .6 1.5l.2.7h.7l1.3.2c.1.3.1.7.1 1 0 .3 0 .7-.1 1l-1.3.2h-.7z"
        ],
        "external": [
            "M21 3v6h-1V4.7l-7.6 7.7-.8-.8L19.3 4H15V3h6zm-4 16.5c0 .3-.2.5-.5.5h-12c-.3 0-.5-.2-.5-.5v-12c0-.3.2-.5.5-.5H12V6H4.5C3.7 6 3 6.7 3 7.5v12c0 .8.7 1.5 1.5 1.5h12c.8 0 1.5-.7 1.5-1.5V12h-1v7.5z"
        ]
    };

    function icon(name) {
        var ns = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('class', 'dci-at-filter-icon');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        (iconPaths[name] || []).forEach(function (data) {
            var path = document.createElementNS(ns, 'path');
            path.setAttribute('d', data);
            svg.appendChild(path);
        });
        return $(svg);
    }

    function renderCategory(item, selected) {
        var option = item.element;
        if (!option || !option.hasAttribute('data-level')) {
            return $('<span>', { 'class': 'dci-at-filter-result dci-at-filter-all' })
                .append(icon('filter'), $('<span>', { 'class': 'dci-at-filter-name' }).text(item.text));
        }

        var level = Number(option.getAttribute('data-level')) || 1;
        var branch = option.getAttribute('data-branch') === '1';
        var hidden = option.getAttribute('data-hidden');
        var custom = option.getAttribute('data-custom');
        var external = option.getAttribute('data-external');
        var $row = $('<span>', {
            'class': 'dci-at-filter-result dci-at-filter-level--' + Math.min(level, 5),
            title: option.title
        });
        if (!selected) {
            // Limita solo il rientro visivo sui display stretti, non i livelli.
            $row[0].style.setProperty('--category-indent', ((level - 1) * 20) + 'px');
        }

        $row.toggleClass('is-hidden-category', !!hidden)
            .toggleClass('is-custom-category', !!custom)
            .toggleClass('has-external-link', !!external)
            .append(icon(level === 1 ? 'root' : branch ? 'branch' : 'leaf'))
            .append($('<span>', { 'class': 'dci-at-filter-name' })
                .text(option.getAttribute(selected ? 'data-path' : 'data-name')));

        var $states = $('<span>', { 'class': 'dci-at-filter-states' });
        [
            { label: hidden, icon: 'hidden', css: 'hidden-category' },
            { label: custom, icon: 'custom', css: 'custom-category' },
            { label: external, icon: 'external', css: 'external-category' }
        ].forEach(function (state) {
            if (!state.label) {
                return;
            }
            var $state = $('<span>', {
                'class': 'dci-at-filter-state ' + state.css,
                title: state.label
            }).append(icon(state.icon), $('<span>', { 'class': 'screen-reader-text' }).text(state.label));
            $states.append($state);
        });
        if ($states.children().length) {
            $row.append($states);
        }
        return $row;
    }

    $filter.on('select2:open.dciAtFilter', function () {
        $('#select2-dci-at-list-term-results').closest('.select2-dropdown')
            .addClass('dci-at-filter-dropdown');
    });
    $filter.select2({
        width: 'resolve',
        templateResult: function (item) {
            return item.element ? renderCategory(item, false) : item.text;
        },
        templateSelection: function (item) {
            return renderCategory(item, true);
        }
    });
});
JS
    );
}
add_action('admin_enqueue_scripts', 'dci_at_enqueue_admin_category_filter', 30);

add_action('pre_get_posts', 'dci_at_filter_admin_elements_by_category');
function dci_at_filter_admin_elements_by_category($query) {
    global $pagenow;
    if (!is_admin() || $pagenow !== 'edit.php' || !$query->is_main_query() || $query->get('post_type') !== 'elemento_trasparenza') {
        return;
    }

    $term_id = dci_at_admin_list_term_id();
    $query->set('tipi_cat_amm_trasp', '');
    if (!$term_id) {
        return;
    }

    $category = ['taxonomy' => 'tipi_cat_amm_trasp', 'field' => 'term_id', 'terms' => [$term_id], 'include_children' => false];
    $existing = $query->get('tax_query');
    $query->set('tax_query', $existing ? ['relation' => 'AND', $existing, $category] : [$category]);
}

/**
 * Stampa i comandi contestuali nella pagina pubblica della categoria.
 *
 * Nessun markup o URL amministrativo viene prodotto per utenti anonimi o senza
 * capability. Le categorie con collegamento esterno non consentono la creazione
 * di contenuti interni; l'eventuale modifica del termine resta disponibile solo
 * a chi possiede la capability della tassonomia.
 *
 * @param WP_Term|null $term Termine corrente; usa quello interrogato se omesso.
 * @return void
 */
function dci_render_trasparenza_contextual_actions($term = null)
{
    if (!is_user_logged_in()) {
        return;
    }

    if (!$term instanceof WP_Term) {
        $term = get_queried_object();
    }

    $resolution = dci_at_contextual_resolve_section($term);
    $actions = array();
    $actions_description = __('Pubblica o gestisci i contenuti collegati.', 'design_comuni_italia');

    if ('external' === $resolution['mode']) {
        $actions_description = __('Aggiorna il collegamento configurato per questa categoria.', 'design_comuni_italia');

        if (dci_at_contextual_user_can_edit_taxonomy_structure()) {
            $edit_term_url = get_edit_term_link($resolution['term']->term_id, 'tipi_cat_amm_trasp');
            if (is_string($edit_term_url) && $edit_term_url !== '') {
                $actions[] = array(
                    'url'   => $edit_term_url,
                    'label' => __('Modifica collegamento', 'design_comuni_italia'),
                    'class' => 'btn btn-outline-primary dci-at-context-actions__link--secondary',
                    'icon'  => '#it-pencil',
                );
            }
        }
    } else {
        $create_url = dci_at_contextual_get_create_url($resolution);
        $manage_url = dci_at_contextual_get_manage_url($resolution);

        if ($create_url !== '') {
            $actions[] = array(
                'url'   => $create_url,
                'label' => __('Aggiungi un elemento', 'design_comuni_italia'),
                'class' => 'btn btn-primary dci-at-context-actions__link--primary',
                'icon'  => '#it-plus',
            );
        }

        if ($manage_url !== '') {
            $actions[] = array(
                'url'   => $manage_url,
                'label' => __('Gestisci gli elementi', 'design_comuni_italia'),
                'class' => 'btn btn-outline-primary dci-at-context-actions__link--secondary',
                'icon'  => '#it-list',
            );
        }
    }

    if (
        1 === (int) get_current_user_id()
        && current_user_can('manage_options')
        && $resolution['term'] instanceof WP_Term
        && current_user_can('edit_term', $resolution['term']->term_id)
    ) {
        $edit_term_url = get_edit_term_link($resolution['term']->term_id, 'tipi_cat_amm_trasp');
        if (is_string($edit_term_url) && $edit_term_url !== '') {
            $actions[] = array(
                'url'   => $edit_term_url,
                'label' => __('Modifica categoria', 'design_comuni_italia'),
                'class' => 'btn btn-outline-primary dci-at-context-actions__link--secondary',
                'icon'  => '#it-pencil',
            );
        }
    }

    if (empty($actions)) {
        return;
    }
    ?>
    <nav class="dci-at-context-actions" aria-label="<?php esc_attr_e('Gestione della categoria', 'design_comuni_italia'); ?>">
        <span class="dci-at-context-actions__heading">
            <strong class="dci-at-context-actions__label">
                <?php esc_html_e('Gestione della categoria', 'design_comuni_italia'); ?>
            </strong>
            <span class="dci-at-context-actions__description">
                <?php echo esc_html($actions_description); ?>
            </span>
        </span>
        <span class="dci-at-context-actions__links">
            <?php foreach ($actions as $action) { ?>
                <a
                    class="dci-at-context-actions__link <?php echo esc_attr($action['class']); ?>"
                    href="<?php echo esc_url($action['url']); ?>"
                >
                    <svg class="dci-at-context-actions__icon" width="18" height="18" aria-hidden="true" focusable="false">
                        <use href="<?php echo esc_attr($action['icon']); ?>"></use>
                    </svg>
                    <span><?php echo esc_html($action['label']); ?></span>
                </a>
            <?php } ?>
        </span>
    </nav>
    <?php
}

/**
 * Stampa il collegamento alla normale scheda WordPress di un contenuto.
 *
 * @param int $post_id ID del contenuto mostrato dalla card.
 * @return void
 */
function dci_render_trasparenza_edit_link($post_id)
{
    $post_id = absint($post_id);

    if (
        $post_id <= 0
        || !is_user_logged_in()
        || !current_user_can('edit_post', $post_id)
    ) {
        return;
    }

    $edit_url = get_edit_post_link($post_id, 'raw');
    if (!is_string($edit_url) || $edit_url === '') {
        return;
    }
    $edit_label = sprintf(
        __('Modifica elemento: %s', 'design_comuni_italia'),
        get_the_title($post_id)
    );
    ?>
    <span class="dci-at-context-edit">
        <a
            class="dci-at-context-edit__link btn btn-outline-primary btn-sm"
            href="<?php echo esc_url($edit_url); ?>"
            aria-label="<?php echo esc_attr($edit_label); ?>"
            title="<?php echo esc_attr($edit_label); ?>"
        >
            <svg class="dci-at-context-edit__icon" width="18" height="18" aria-hidden="true" focusable="false">
                <use href="#it-pencil"></use>
            </svg>
            <span><?php esc_html_e('Modifica elemento', 'design_comuni_italia'); ?></span>
        </a>
    </span>
    <?php
}

/**
 * Carica lo stile frontend nelle pagine della Trasparenza.
 *
 * Il foglio serve anche ai pulsanti pubblici "Apri dettaglio" e alle regole
 * responsive delle card: deve quindi essere disponibile anche agli anonimi.
 *
 * @return void
 */
function dci_at_contextual_enqueue_frontend_style()
{
    $is_transparency_page = is_page_template('page-templates/amministrazione-trasparente.php');
    $is_transparency_taxonomy = is_tax('tipi_cat_amm_trasp');
    if (!$is_transparency_page && !$is_transparency_taxonomy) {
        return;
    }

    $style_path = get_template_directory() . '/assets/css/trasparenza-contestuale.css';
    wp_enqueue_style(
        'dci-trasparenza-contestuale',
        get_template_directory_uri() . '/assets/css/trasparenza-contestuale.css',
        array('dci-wp-style'),
        file_exists($style_path) ? filemtime($style_path) : null
    );
}
add_action('wp_enqueue_scripts', 'dci_at_contextual_enqueue_frontend_style');

/**
 * Carica la persistenza del menu soltanto nella pagina principale della
 * Amministrazione Trasparente. Lo stato resta nel browser e non genera
 * scritture sul database del sito in produzione.
 *
 * @return void
 */
function dci_at_enqueue_transparency_menu_state()
{
    if (!is_page_template('page-templates/amministrazione-trasparente.php')) {
        return;
    }

    $script_path = get_template_directory() . '/assets/js/trasparenza-menu-state.js';

    wp_enqueue_script(
        'dci-trasparenza-menu-state',
        get_template_directory_uri() . '/assets/js/trasparenza-menu-state.js',
        array(),
        file_exists($script_path) ? filemtime($script_path) : null,
        true
    );
}
add_action('wp_enqueue_scripts', 'dci_at_enqueue_transparency_menu_state');

/**
 * Carica il raccordo cromatico nelle pagine di Amministrazione Trasparente.
 * Il colore viene letto dallo stile effettivo dell'intestazione, includendo
 * quindi le regole inserite tramite il CSS aggiuntivo di WordPress.
 *
 * @return void
 */
function dci_at_enqueue_theme_colors()
{
    if (!is_tax('tipi_cat_amm_trasp')) {
        return;
    }

    $script_path = get_template_directory() . '/assets/js/trasparenza-theme-colors.js';

    wp_enqueue_script(
        'dci-trasparenza-theme-colors',
        get_template_directory_uri() . '/assets/js/trasparenza-theme-colors.js',
        array(),
        file_exists($script_path) ? filemtime($script_path) : null,
        true
    );
}
add_action('wp_enqueue_scripts', 'dci_at_enqueue_theme_colors');

/**
 * Legge e valida il contesto della schermata `post-new.php`.
 *
 * Gli input vengono sempre deslashati e sanificati. Il termine deve appartenere
 * alla tassonomia prevista, non deve avere un link esterno e deve risolversi
 * esattamente nel CPT richiesto dall'URL.
 *
 * @return array<string,mixed>|WP_Error Contesto valido oppure errore.
 */
function dci_at_contextual_get_new_screen_context()
{
    if (!isset($_GET['dci_at_term'])) {
        return new WP_Error('dci_at_no_context', __('Contesto non presente.', 'design_comuni_italia'));
    }

    $term_id = absint(wp_unslash($_GET['dci_at_term']));
    $post_type = isset($_GET['post_type'])
        ? sanitize_key(wp_unslash($_GET['post_type']))
        : 'post';
    $term = $term_id > 0 ? get_term($term_id, 'tipi_cat_amm_trasp') : null;

    if (!$term instanceof WP_Term || is_wp_error($term)) {
        return new WP_Error('dci_at_invalid_term', __('La sezione richiesta non esiste.', 'design_comuni_italia'));
    }

    $resolution = dci_at_contextual_resolve_section($term);

    if ('external' === $resolution['mode']) {
        return new WP_Error('dci_at_external_term', __('La sezione utilizza un collegamento esterno.', 'design_comuni_italia'));
    }

    if (
        empty($resolution['registered'])
        || $post_type === ''
        || $post_type !== $resolution['post_type']
    ) {
        return new WP_Error('dci_at_wrong_post_type', __('La tipologia richiesta non gestisce questa sezione.', 'design_comuni_italia'));
    }

    if (!dci_at_contextual_user_can_create($resolution)) {
        return new WP_Error('dci_at_forbidden', __('Non hai i permessi per creare contenuti in questa sezione.', 'design_comuni_italia'));
    }

    return $resolution;
}

/**
 * Interrompe `post-new.php` quando il parametro contestuale e' manipolato.
 *
 * La schermata di creazione normale, priva di `dci_at_term`, resta invariata.
 *
 * @return void
 */
function dci_at_contextual_validate_new_screen()
{
    if (!isset($_GET['dci_at_term'])) {
        return;
    }

    $context = dci_at_contextual_get_new_screen_context();
    if (is_wp_error($context)) {
        wp_die(
            esc_html($context->get_error_message()),
            esc_html__('Contesto Amministrazione Trasparente non valido', 'design_comuni_italia'),
            array('response' => 403)
        );
    }
}
add_action('load-post-new.php', 'dci_at_contextual_validate_new_screen');

/**
 * Crea l'azione del nonce legandola a termine e CPT.
 *
 * @param int    $term_id ID del termine.
 * @param string $post_type CPT contestuale.
 * @return string Azione del nonce.
 */
function dci_at_contextual_nonce_action($term_id, $post_type)
{
    return 'dci_at_context_' . absint($term_id) . '_' . sanitize_key($post_type);
}

/**
 * Mostra il contesto e i campi di sicurezza nella nuova scheda WordPress.
 *
 * Il termine resta presente in un input hidden e il nonce viene verificato di
 * nuovo durante il salvataggio. Il JavaScript migliora l'interfaccia, ma non e'
 * mai l'unica protezione.
 *
 * @param WP_Post $post Auto-draft aperto da WordPress.
 * @return void
 */
function dci_at_contextual_render_admin_context($post)
{
    if (!$post instanceof WP_Post || !isset($_GET['dci_at_term'])) {
        return;
    }

    $context = dci_at_contextual_get_new_screen_context();
    if (is_wp_error($context) || $post->post_type !== $context['post_type']) {
        return;
    }

    $term_id = absint($context['term']->term_id);
    $post_type = sanitize_key($context['post_type']);
    ?>
    <div
        class="notice notice-info dci-at-admin-context"
        role="status"
        data-dci-at-context="1"
        data-post-type="<?php echo esc_attr($post_type); ?>"
        data-term-slug="<?php echo esc_attr($context['term']->slug); ?>"
        data-reference-year-required="<?php echo dci_at_section_flag($context['term'], DCI_AT_SECTION_REFERENCE_YEAR) ? '1' : '0'; ?>"
        data-section-value="<?php echo esc_attr($context['section_value']); ?>"
    >
        <p>
            <strong><?php esc_html_e('Categoria di destinazione:', 'design_comuni_italia'); ?></strong>
            <?php echo esc_html($context['term']->name); ?>
        </p>
        <p><?php esc_html_e('La destinazione e\' bloccata per evitare una pubblicazione nella sottosezione sbagliata.', 'design_comuni_italia'); ?></p>
    </div>
    <input type="hidden" name="dci_at_term" value="<?php echo esc_attr($term_id); ?>">
    <input type="hidden" name="dci_at_context_post_type" value="<?php echo esc_attr($post_type); ?>">
    <input type="hidden" name="dci_at_context_new" value="1">
    <?php
    wp_nonce_field(
        dci_at_contextual_nonce_action($term_id, $post_type),
        'dci_at_context_nonce',
        false
    );
}
add_action('edit_form_after_title', 'dci_at_contextual_render_admin_context', 20);

/**
 * Carica gli asset admin solo nella nuova scheda contestuale valida.
 *
 * @param string $hook_suffix Identificativo della schermata amministrativa.
 * @return void
 */
function dci_at_contextual_enqueue_admin_assets($hook_suffix)
{
    if ('post-new.php' !== $hook_suffix || !isset($_GET['dci_at_term'])) {
        return;
    }

    $context = dci_at_contextual_get_new_screen_context();
    if (is_wp_error($context)) {
        return;
    }

    $style_path = get_template_directory() . '/assets/css/trasparenza-contestuale.css';
    $script_path = get_template_directory() . '/assets/js/trasparenza-contestuale.js';

    wp_enqueue_style(
        'dci-trasparenza-contestuale',
        get_template_directory_uri() . '/assets/css/trasparenza-contestuale.css',
        array(),
        file_exists($style_path) ? filemtime($style_path) : null
    );
    wp_enqueue_script(
        'dci-trasparenza-contestuale',
        get_template_directory_uri() . '/assets/js/trasparenza-contestuale.js',
        array('jquery'),
        file_exists($script_path) ? filemtime($script_path) : null,
        true
    );
}
add_action('admin_enqueue_scripts', 'dci_at_contextual_enqueue_admin_assets', 30);

/**
 * Valida i campi contestuali inviati dal form di un nuovo contenuto.
 *
 * Il controllo richiede auto-draft originario, nonce, capability sul singolo
 * post, corrispondenza del CPT e una nuova risoluzione del termine. In questo
 * modo la manipolazione del DOM o della richiesta POST non puo' cambiare sezione.
 *
 * @param int    $post_id ID del post in salvataggio.
 * @param string $expected_post_type CPT previsto dall'hook.
 * @return array<string,mixed>|WP_Error Contesto verificato oppure errore.
 */
function dci_at_contextual_get_posted_context($post_id, $expected_post_type)
{
    $post_id = absint($post_id);
    $expected_post_type = sanitize_key($expected_post_type);

    if (
        !isset($_POST['dci_at_context_new'])
        || '1' !== sanitize_text_field(wp_unslash($_POST['dci_at_context_new']))
        || !isset($_POST['original_post_status'])
        || 'auto-draft' !== sanitize_text_field(wp_unslash($_POST['original_post_status']))
    ) {
        return new WP_Error('dci_at_not_new', __('Il contenuto non proviene da una nuova scheda contestuale.', 'design_comuni_italia'));
    }

    $term_id = isset($_POST['dci_at_term']) ? absint(wp_unslash($_POST['dci_at_term'])) : 0;
    $posted_post_type = isset($_POST['dci_at_context_post_type'])
        ? sanitize_key(wp_unslash($_POST['dci_at_context_post_type']))
        : '';
    $nonce = isset($_POST['dci_at_context_nonce'])
        ? sanitize_text_field(wp_unslash($_POST['dci_at_context_nonce']))
        : '';

    if (
        $post_id <= 0
        || $term_id <= 0
        || $posted_post_type !== $expected_post_type
        || get_post_type($post_id) !== $expected_post_type
        || !wp_verify_nonce($nonce, dci_at_contextual_nonce_action($term_id, $expected_post_type))
        || !current_user_can('edit_post', $post_id)
    ) {
        return new WP_Error('dci_at_invalid_posted_context', __('Il contesto inviato non e\' valido.', 'design_comuni_italia'));
    }

    $term = get_term($term_id, 'tipi_cat_amm_trasp');
    if (!$term instanceof WP_Term || is_wp_error($term)) {
        return new WP_Error('dci_at_invalid_posted_term', __('La sezione inviata non esiste.', 'design_comuni_italia'));
    }

    $resolution = dci_at_contextual_resolve_section($term);
    if (
        empty($resolution['registered'])
        || $resolution['post_type'] !== $expected_post_type
        || 'external' === $resolution['mode']
    ) {
        return new WP_Error('dci_at_changed_resolution', __('La modalita\' della sezione e\' cambiata.', 'design_comuni_italia'));
    }

    return $resolution;
}

/**
 * Impone lato server il termine al nuovo Elemento Trasparenza contestuale.
 *
 * L'hook ha priorita' successiva al salvataggio CMB2. `wp_set_object_terms()` e'
 * eseguito soltanto per il nuovo elemento proveniente da questo flusso; una
 * normale modifica di contenuti esistenti non entra mai in questa funzione.
 *
 * @param int     $post_id ID del post.
 * @param WP_Post $post Post in salvataggio.
 * @param bool    $update Indica un aggiornamento WordPress.
 * @return void
 */
function dci_at_contextual_save_standard_term($post_id, $post, $update)
{
    unset($update);

    if (
        (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
        || wp_is_post_autosave($post_id)
        || wp_is_post_revision($post_id)
        || !$post instanceof WP_Post
        || 'elemento_trasparenza' !== $post->post_type
    ) {
        return;
    }

    $context = dci_at_contextual_get_posted_context($post_id, 'elemento_trasparenza');
    if (
        is_wp_error($context)
        || 'standard' !== $context['mode']
        || !dci_at_contextual_user_can_assign_existing_terms()
        || !dci_at_contextual_standard_term_is_available($context['term']->term_id)
    ) {
        return;
    }

    wp_set_object_terms(
        absint($post_id),
        array(absint($context['term']->term_id)),
        'tipi_cat_amm_trasp',
        false
    );
}
add_action('save_post_elemento_trasparenza', 'dci_at_contextual_save_standard_term', 100, 3);

/**
 * Impone il valore della sezione al nuovo incarico dirigenziale contestuale.
 *
 * Il meta esistente viene aggiornato solo nel primo salvataggio contestuale;
 * incarichi gia' pubblicati o aperti dal normale editor non vengono riclassificati.
 *
 * @param int     $post_id ID del post.
 * @param WP_Post $post Post in salvataggio.
 * @param bool    $update Indica un aggiornamento WordPress.
 * @return void
 */
function dci_at_contextual_save_manager_section($post_id, $post, $update)
{
    unset($update);

    if (
        (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
        || wp_is_post_autosave($post_id)
        || wp_is_post_revision($post_id)
        || !$post instanceof WP_Post
        || 'incarico_dirig' !== $post->post_type
    ) {
        return;
    }

    $context = dci_at_contextual_get_posted_context($post_id, 'incarico_dirig');
    if (
        is_wp_error($context)
        || 'dedicated' !== $context['mode']
        || !in_array($context['section_value'], array('vertice', 'dirigenti', 'cessati'), true)
    ) {
        return;
    }

    update_post_meta(
        absint($post_id),
        '_dci_incarico_dirigenziale_sezione_pubblicazione',
        sanitize_key($context['section_value'])
    );
}
add_action('save_post_incarico_dirig', 'dci_at_contextual_save_manager_section', 100, 3);

/**
 * Finalizza i valori contestuali dopo il salvataggio generico di CMB2.
 *
 * WordPress esegue `save_post_{post_type}` prima di `save_post`; CMB2 e'
 * collegato al secondo hook con priorita' 10. Il controllo specifico resta
 * disponibile sui due CPT, mentre questa finalizzazione a priorita' 100
 * garantisce che CMB2 non possa sovrascrivere il termine o la sezione bloccati.
 * Tutte le verifiche di nonce, auto-draft e capability vengono ripetute dalle
 * funzioni richiamate.
 *
 * @param int     $post_id ID del post.
 * @param WP_Post $post Post in salvataggio.
 * @param bool    $update Indica un aggiornamento WordPress.
 * @return void
 */
function dci_at_contextual_finalize_after_cmb2($post_id, $post, $update)
{
    if (!$post instanceof WP_Post) {
        return;
    }

    if ('elemento_trasparenza' === $post->post_type) {
        dci_at_contextual_save_standard_term($post_id, $post, $update);
    } elseif ('incarico_dirig' === $post->post_type) {
        dci_at_contextual_save_manager_section($post_id, $post, $update);
    }
}
add_action('save_post', 'dci_at_contextual_finalize_after_cmb2', 100, 3);

/**
 * Analizza in sola lettura le capability dei ruoli editoriali Trasparenza.
 *
 * Sono considerati operatori editoriali i ruoli non amministrativi che possono
 * creare o pubblicare Elementi Trasparenza. Il controllo segnala sia l'assenza
 * di `assign_terms`, necessaria per associare sezioni esistenti, sia l'eventuale
 * presenza di capability strutturali. Non vengono aggiunti o rimossi permessi.
 *
 * @return array<string,array<string,mixed>> Esito dell'analisi per ruolo.
 */
function dci_at_contextual_audit_publisher_role_capabilities()
{
    $post_type_object = get_post_type_object('elemento_trasparenza');
    $taxonomy_object = get_taxonomy('tipi_cat_amm_trasp');

    if (!$post_type_object || !$taxonomy_object) {
        return array();
    }

    $publisher_capabilities = array_filter(array(
        isset($post_type_object->cap->create_posts) ? $post_type_object->cap->create_posts : '',
        isset($post_type_object->cap->publish_posts) ? $post_type_object->cap->publish_posts : '',
    ));
    $assign_capability = isset($taxonomy_object->cap->assign_terms)
        ? (string) $taxonomy_object->cap->assign_terms
        : '';
    $structural_capabilities = array_filter(array(
        isset($taxonomy_object->cap->manage_terms) ? $taxonomy_object->cap->manage_terms : '',
        isset($taxonomy_object->cap->edit_terms) ? $taxonomy_object->cap->edit_terms : '',
        isset($taxonomy_object->cap->delete_terms) ? $taxonomy_object->cap->delete_terms : '',
    ));
    $role_names = wp_roles()->role_names;
    $results = array();

    foreach (wp_roles()->role_objects as $role_key => $role) {
        if ($role->has_cap('manage_options')) {
            continue;
        }

        $is_publisher = false;
        foreach ($publisher_capabilities as $publisher_capability) {
            if ($role->has_cap($publisher_capability)) {
                $is_publisher = true;
                break;
            }
        }

        if (!$is_publisher) {
            continue;
        }

        $unexpected_capabilities = array();
        foreach ($structural_capabilities as $structural_capability) {
            if ($role->has_cap($structural_capability)) {
                $unexpected_capabilities[] = (string) $structural_capability;
            }
        }

        $results[$role_key] = array(
            'label'                 => isset($role_names[$role_key])
                ? translate_user_role($role_names[$role_key])
                : $role_key,
            'missing_assign'        => $assign_capability !== '' && !$role->has_cap($assign_capability),
            'unexpected_structural' => array_values(array_unique($unexpected_capabilities)),
        );
    }

    return $results;
}

/**
 * Mostra un avviso diagnostico senza modificare i ruoli del sito.
 *
 * L'operatore privo di `assign_terms` riceve un messaggio esplicito. Gli utenti
 * amministrativi o autorizzati a modificare i termini vedono anche il riepilogo
 * dei ruoli editoriali con capability mancanti o strutturali da rivedere.
 *
 * @return void
 */
function dci_at_contextual_render_capability_audit_notice()
{
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (
        !$screen
        || (
            'elemento_trasparenza' !== $screen->post_type
            && 'tipi_cat_amm_trasp' !== $screen->taxonomy
        )
    ) {
        return;
    }

    $create_capability = dci_at_contextual_get_post_type_capability(
        'elemento_trasparenza',
        'create_posts'
    );
    $current_user_is_publisher = $create_capability !== '' && current_user_can($create_capability);

    if ($current_user_is_publisher && !dci_at_contextual_user_can_assign_existing_terms()) {
        ?>
        <div class="notice notice-error">
            <p>
                <strong><?php esc_html_e('Capability Trasparenza mancante:', 'design_comuni_italia'); ?></strong>
                <?php esc_html_e('puoi creare contenuti, ma non possiedi il permesso necessario per associarli a una sezione esistente. Richiedi esclusivamente la capability assign_tipi_cat_amm_trasp.', 'design_comuni_italia'); ?>
            </p>
        </div>
        <?php
    }

    if (!current_user_can('manage_options') && !dci_at_contextual_user_can_edit_taxonomy_structure()) {
        return;
    }

    $audit = dci_at_contextual_audit_publisher_role_capabilities();
    $issues = array_filter(
        $audit,
        static function ($role_status) {
            return !empty($role_status['missing_assign'])
                || !empty($role_status['unexpected_structural']);
        }
    );

    if (empty($issues)) {
        return;
    }
    ?>
    <div class="notice notice-warning">
        <p>
            <strong><?php esc_html_e('Verifica capability degli operatori Trasparenza', 'design_comuni_italia'); ?></strong>
        </p>
        <ul>
            <?php foreach ($issues as $role_status) { ?>
                <li>
                    <strong><?php echo esc_html($role_status['label']); ?>:</strong>
                    <?php if (!empty($role_status['missing_assign'])) { ?>
                        <?php esc_html_e('manca assign_tipi_cat_amm_trasp.', 'design_comuni_italia'); ?>
                    <?php } ?>
                    <?php if (!empty($role_status['unexpected_structural'])) { ?>
                        <?php
                        printf(
                            /* translators: %s: elenco capability strutturali. */
                            esc_html__('capability strutturali presenti da verificare: %s.', 'design_comuni_italia'),
                            esc_html(implode(', ', $role_status['unexpected_structural']))
                        );
                        ?>
                    <?php } ?>
                </li>
            <?php } ?>
        </ul>
        <p><?php esc_html_e('Il tema non modifica automaticamente alcun ruolo o capability.', 'design_comuni_italia'); ?></p>
    </div>
    <?php
}
add_action('admin_notices', 'dci_at_contextual_render_capability_audit_notice');

/**
 * Filtra l'elenco degli incarichi dirigenziali per la sezione contestuale.
 *
 * @param WP_Query $query Query amministrativa corrente.
 * @return void
 */
function dci_at_contextual_filter_manager_admin_list($query)
{
    if (
        !is_admin()
        || !$query->is_main_query()
        || !isset($_GET['dci_at_term'])
        || 'incarico_dirig' !== sanitize_key((string) $query->get('post_type'))
    ) {
        return;
    }

    $term_id = absint(wp_unslash($_GET['dci_at_term']));
    $resolution = dci_at_contextual_resolve_section($term_id);

    if (
        'dedicated' !== $resolution['mode']
        || 'incarico_dirig' !== $resolution['post_type']
        || !in_array($resolution['section_value'], array('vertice', 'dirigenti', 'cessati'), true)
        || !dci_at_contextual_user_can_post_type('incarico_dirig', 'edit_posts')
    ) {
        return;
    }

    $meta_query = (array) $query->get('meta_query');
    $meta_query[] = array(
        'key'     => '_dci_incarico_dirigenziale_sezione_pubblicazione',
        'value'   => sanitize_key($resolution['section_value']),
        'compare' => '=',
    );
    $query->set('meta_query', $meta_query);
}
add_action('pre_get_posts', 'dci_at_contextual_filter_manager_admin_list');
