<?php
/** Statistiche aggregate del pannello Elementi Trasparenza. */
if (!defined('ABSPATH')) {
    exit;
}
require_once dirname(__DIR__) . '/trasparenza-extra-sections.php';
require_once dirname(__DIR__) . '/trasparenza-overview-cache.php';

function dci_at_overview_post_types() {
    return array('elemento_trasparenza', 'atto_concessione', 'bando', 'titolare_incarico', 'incarico_dirig', 'incarichi_dip');
}

/**
 * Calcola visibilità effettiva e sezioni prive di elementi, senza query nei cicli.
 * Le sezioni esterne/non applicabili e le gestioni non incluse sono punti di accesso gestiti
 * altrove: non risultano vuote e rendono navigabili anche i loro contenitori.
 * Le descrizioni introduttive non sono considerate elementi pubblicati.
 */
function dci_at_overview_section_counts($nodes, $occupied_ids) {
    $visible = array();
    $visiting = array();
    $is_visible = static function ($id) use (&$is_visible, &$visible, &$visiting, $nodes) {
        if (isset($visible[$id])) {
            return $visible[$id];
        }
        if (!isset($nodes[$id]) || isset($visiting[$id])) {
            return false;
        }
        $visiting[$id] = true;
        $node = $nodes[$id];
        $visible[$id] = $node['visible'] && (!$node['parent'] || $is_visible($node['parent']));
        unset($visiting[$id]);
        return $visible[$id];
    };
    foreach (array_keys($nodes) as $id) {
        $is_visible($id);
    }

    // Anche una figlia nascosta rende la voce un contenitore, non una foglia.
    $has_children = array();
    foreach ($nodes as $node) {
        if ($node['parent']) {
            $has_children[$node['parent']] = true;
        }
    }
    $occupied = array_fill_keys(array_map('intval', $occupied_ids), true);
    $covered = array();
    foreach ($nodes as $id => $node) {
        if (!$visible[$id] || (!isset($occupied[$id]) && !$node['managed_elsewhere'])) {
            continue;
        }
        // Ogni antenato è visitato al massimo una volta; gestisce anche dati ciclici.
        while ($id && !isset($covered[$id]) && !empty($visible[$id])) {
            $covered[$id] = true;
            $id = $nodes[$id]['parent'];
        }
    }
    $empty_ids = array();
    foreach ($visible as $id => $shown) {
        if ($shown && !isset($has_children[$id]) && !isset($covered[$id])) {
            $empty_ids[] = (int) $id;
        }
    }
    return array('visible_sections' => count(array_filter($visible)), 'visible_section_ids' => array_keys(array_filter($visible)), 'empty_sections' => count($empty_ids), 'empty_section_ids' => $empty_ids);
}

/**
 * Confronta i termini ricevuti con i percorsi della struttura del tema.
 * Applica le stesse equivalenze ed esclusioni dell'elenco categorie.
 * Nessuna modifica ai dati.
 */
function dci_at_overview_extra_section_ids($nodes, $structure) {
    return dci_at_extra_section_ids($nodes, $structure);
}

/** Ordine della mappa, con gli antenati necessari per ricostruire ogni pagina dell'elenco. */
function dci_at_overview_section_list($nodes, $counts) {
    uasort($nodes, static function ($a, $b) {
        return ($a['order'] <=> $b['order']) ?: strnatcasecmp($a['name'], $b['name']);
    });
    $children = array();
    foreach ($nodes as $id => $node) {
        $parent = isset($nodes[$node['parent']]) ? $node['parent'] : 0;
        $children[$parent][] = $id;
    }
    $items = array();
    $visit = static function ($id, $ancestors) use (&$visit, &$items, $nodes, $children, $counts) {
        if (isset($items[$id])) {
            return;
        }
        $node = $nodes[$id];
        $items[$id] = array(
            'id' => $id,
            'name' => $node['name'],
            'slug' => $node['slug'],
            'ancestors' => $ancestors,
            'description' => dci_at_overview_excerpt($node['description']),
            'normativa' => dci_at_overview_excerpt($node['normativa']),
            'published' => $counts[$id],
        );
        $ancestors[$id] = $node['name'];
        foreach ($children[$id] ?? array() as $child) {
            $visit($child, $ancestors);
        }
    };
    foreach (array_merge($children[0] ?? array(), array_keys($nodes)) as $id) {
        $visit($id, array());
    }
    return $items;
}

/** Finestra ordinaria, con le stesse restrizioni di lettura del sito pubblico. */
function dci_at_overview_publication_condition($period_start_year, $post_types) {
    global $wpdb;
    $condition = $wpdb->prepare(
        "p.post_date BETWEEN %s AND %s AND p.post_password = ''",
        $period_start_year . '-01-01 00:00:00', current_time('mysql')
    );
    if (!function_exists('members_can_user_view_post')) {
        return $condition;
    }

    $placeholders = implode(', ', array_fill(0, count($post_types), '%s'));
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type IN ($placeholders)
         AND p.post_status = %s AND $condition",
        array_merge($post_types, array('publish'))
    ));
    if ($wpdb->last_error !== '') {
        return new WP_Error('dci_at_overview_unavailable', 'Statistiche temporaneamente non disponibili.');
    }
    $restricted = array();
    foreach (array_chunk(array_map('intval', $ids), 500) as $batch) {
        update_meta_cache('post', $batch);
        foreach ($batch as $id) {
            if (!dci_members_can_user_view_post(0, $id)) {
                $restricted[] = $id;
            }
        }
    }
    if ($restricted) {
        $condition .= ' AND p.ID NOT IN (' . implode(',', $restricted) . ')';
    }
    return $condition;
}

/**
 * Una lettura delle sezioni con metadati in blocco e conteggi aggregati.
 * Il risultato condiviso non contiene dati personali o contenuti riservati.
 */
function dci_at_build_transparency_overview() {
    if (!function_exists('dci_tipi_cat_amm_trasp_array')) {
        return new WP_Error('dci_at_structure_unavailable', 'Struttura predefinita della Trasparenza non disponibile.');
    }

    $terms = get_terms(array(
        'taxonomy' => 'tipi_cat_amm_trasp',
        'hide_empty' => false,
        'orderby' => 'none',
        'update_term_meta_cache' => true,
    ));
    if (is_wp_error($terms)) {
        return $terms;
    }
    $custom = dci_elemento_trasparenza_get_custom_type_terms();
    // Il template pubblico dei bandi usa la voce BDNCP. La voce precedente segue l'elenco standard.
    unset($custom['Contratti Pubblici']);
    if (in_array(dci_get_option('ck_incarichidirigenziali_cessati_automatico', 'Trasparenza'), array('false', ''), true)) {
        unset($custom['Dirigenti cessati']);
    }
    $post_types = dci_at_overview_post_types();
    $manager_labels = function_exists('dci_incarico_dirigenziale_sections') ? dci_incarico_dirigenziale_sections() : array();
    $nodes = array();
    foreach ($terms as $term) {
        $political = function_exists('dci_at_contextual_has_complex_political_workflow')
            && dci_at_contextual_has_complex_political_workflow(array('mode' => 'standard', 'term' => $term));
        $custom_type = isset($custom[$term->name]) && dci_at_is_mapped_section($term)
            ? $custom[$term->name]['post_type'] : '';
        $count_custom = $custom_type !== '' && in_array($custom_type, $post_types, true);
        $manager_section = array_search($term->name, $manager_labels, true);
        $external = '' !== trim((string) get_term_meta($term->term_id, 'term_url', true));
        $nodes[(int) $term->term_id] = array(
            'name' => $term->name,
            'slug' => $term->slug,
            'parent' => (int) $term->parent,
            'order' => (int) get_term_meta($term->term_id, 'ordinamento', true),
            'description' => $term->description,
            'normativa' => (string) get_term_meta($term->term_id, 'normativa', true),
            'visible' => '1' === (string) get_term_meta($term->term_id, 'visualizza_elemento', true),
            'custom_post_type' => $count_custom ? $custom_type : '',
            'custom_section' => false !== $manager_section ? (string) $manager_section : '',
            'external' => $external,
            'managed_elsewhere' => ($custom_type !== '' && !$count_custom) || $political || $external
                || '1' === (string) get_term_meta($term->term_id, 'obbligo_non_applicabile', true),
        );
    }

    global $wpdb;
    $period_start_year = dci_at_public_start_year();
    $public_window = dci_at_overview_publication_condition($period_start_year, $post_types);
    if (is_wp_error($public_window)) {
        return $public_window;
    }
    $placeholders = implode(', ', array_fill(0, count($post_types), '%s'));
    $totals = $wpdb->get_results($wpdb->prepare(
        "SELECT p.post_type, COUNT(*) AS published, MAX(p.post_modified_gmt) AS last_updated_gmt,
                SUM(CASE WHEN $public_window THEN 1 ELSE 0 END) AS in_period
         FROM {$wpdb->posts} p WHERE p.post_type IN ($placeholders) AND p.post_status = %s
         GROUP BY p.post_type",
        array_merge($post_types, array('publish'))
    ), ARRAY_A);
    if (!is_array($totals) || $wpdb->last_error !== '') {
        return new WP_Error('dci_at_overview_unavailable', 'Statistiche temporaneamente non disponibili.');
    }
    $section_totals = $wpdb->get_results($wpdb->prepare(
        "SELECT tt.term_id, COUNT(DISTINCT p.ID) AS published
         FROM {$wpdb->term_taxonomy} tt
         INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
         INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
         WHERE tt.taxonomy = %s AND p.post_type = %s AND p.post_status = %s AND $public_window
         GROUP BY tt.term_id",
        'tipi_cat_amm_trasp', 'elemento_trasparenza', 'publish'
    ), ARRAY_A);
    if (!is_array($section_totals) || $wpdb->last_error !== '') {
        return new WP_Error('dci_at_overview_unavailable', 'Statistiche temporaneamente non disponibili.');
    }
    $direct_counts = array();
    foreach ($section_totals as $row) {
        $direct_counts[(int) $row['term_id']] = (int) $row['published'];
    }
    $totals_by_type = array();
    $published = 0;
    $last_updated = null;
    foreach ($totals as $row) {
        $totals_by_type[$row['post_type']] = $row;
        $published += (int) $row['published'];
        if (!empty($row['last_updated_gmt']) && (null === $last_updated || $row['last_updated_gmt'] > $last_updated)) {
            $last_updated = $row['last_updated_gmt'];
        }
    }
    $manager_counts = array();
    if (!empty($totals_by_type['incarico_dirig']['in_period'])) {
        // Metadati duplicati non moltiplicano i record nella stessa sezione.
        $manager_totals = $wpdb->get_results($wpdb->prepare(
            "SELECT pm.meta_value, COUNT(DISTINCT p.ID) AS published
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
             WHERE p.post_type = %s AND p.post_status = %s AND pm.meta_key = %s AND $public_window
             GROUP BY pm.meta_value",
            'incarico_dirig', 'publish', '_dci_incarico_dirigenziale_sezione_pubblicazione'
        ), ARRAY_A);
        if (!is_array($manager_totals) || $wpdb->last_error !== '') {
            return new WP_Error('dci_at_overview_unavailable', 'Statistiche temporaneamente non disponibili.');
        }
        foreach ($manager_totals as $row) {
            $manager_counts[$row['meta_value']] = (int) $row['published'];
        }
    }
    $section_counts = dci_at_overview_direct_counts($nodes, $direct_counts, $totals_by_type, $manager_counts);
    $occupied_ids = array_keys(array_filter($section_counts));
    $result = dci_at_overview_section_counts($nodes, $occupied_ids);
    // Riutilizza la visibilità effettiva: esclude anche i discendenti di voci nascoste.
    $visible_keys = array_fill_keys($result['visible_section_ids'], true);
    $visible_nodes = array_intersect_key($nodes, $visible_keys);
    $extra_ids = dci_at_overview_extra_section_ids($visible_nodes, dci_tipi_cat_amm_trasp_array());
    $extra_keys = array_fill_keys($extra_ids, true);
    $sections = dci_at_overview_section_list($nodes, $section_counts);
    $section_groups = array(
        'visible' => array_diff_key($visible_keys, $extra_keys),
        'hidden' => array_diff_key($nodes, $visible_keys),
        'extra' => $extra_keys,
        'empty' => array_fill_keys($result['empty_section_ids'], true),
        'parent' => array_fill_keys(dci_at_overview_parent_content_ids($nodes, $result['visible_section_ids'], $occupied_ids), true),
    );
    foreach ($section_groups as $kind => $keys) {
        $result[$kind . '_section_list'] = array_values(array_intersect_key($sections, $keys));
        $result[$kind . '_sections'] = count($result[$kind . '_section_list']);
    }
    unset($result['empty_section_ids'], $result['visible_section_ids']);
    $result['published'] = $published;
    $result['last_updated_gmt'] = $last_updated;
    $result['period_start_year'] = $period_start_year;
    $result['generated_at'] = time();
    return $result;
}

/** Usa il tipo esposto dal template della sezione, senza sommare le figlie. */
function dci_at_overview_direct_counts($nodes, $direct_counts, $totals_by_type, $manager_counts) {
    foreach ($nodes as $id => $node) {
        $type = $node['custom_post_type'];
        if ($node['external']) {
            $direct_counts[$id] = 0;
        } elseif ('incarico_dirig' === $type) {
            $direct_counts[$id] = (int) ($manager_counts[$node['custom_section']] ?? 0);
        } elseif ($type !== '') {
            $direct_counts[$id] = (int) ($totals_by_type[$type]['in_period'] ?? 0);
        } else {
            $direct_counts[$id] = $direct_counts[$id] ?? 0;
        }
    }
    return $direct_counts;
}

/** Contenitori visibili con contenuto diretto, senza propagazione dagli antenati o dai figli. */
function dci_at_overview_parent_content_ids($nodes, $visible_ids, $direct_ids) {
    $parents = array();
    foreach ($nodes as $node) {
        if ($node['parent']) {
            $parents[(int) $node['parent']] = true;
        }
    }
    return array_map('intval', array_keys(array_intersect_key(
        $parents,
        array_fill_keys($visible_ids, true),
        array_fill_keys($direct_ids, true)
    )));
}

/** Data calcolata nel fuso orario del sito: primo gennaio di cinque anni fa. */
function dci_at_overview_empty_section_title($period_start_year) {
    return sprintf('Sezioni senza contenuti dal 01/01/%d', $period_start_year);
}

/** Titoli e descrizioni condivisi da riepilogo ed endpoint degli elenchi. */
function dci_at_overview_panels($period_start_year) {
    return array(
        'visible' => array('title' => 'Sezioni visibili', 'description' => 'Voci visibili della struttura della Trasparenza, con le sezioni aggiuntive consultabili a parte.', 'empty' => 'Nessuna sezione visibile rilevata.'),
        'hidden' => array('title' => 'Sezioni nascoste', 'description' => 'Voci nascoste nella mappa pubblica, comprese le sottosezioni di una voce nascosta.', 'empty' => 'Nessuna sezione nascosta rilevata.'),
        'extra' => array('title' => 'Sezioni aggiuntive', 'description' => 'Voci visibili fuori dalla struttura corrente del tema, tenuto conto delle denominazioni equivalenti e delle voci previste per l’ente.', 'empty' => 'Nessuna sezione aggiuntiva rilevata.'),
        'empty' => array('title' => dci_at_overview_empty_section_title($period_start_year), 'description' => 'Sezioni visibili senza figli e senza contenuti direttamente reperibili nel periodo.', 'empty' => 'Nessuna sezione senza contenuti rilevata.'),
        'parent' => array('title' => 'Categorie con figli e contenuti', 'description' => 'Contenitori visibili con contenuti direttamente reperibili nel periodo.', 'empty' => 'Nessuna categoria con figli e contenuti diretti rilevata.'),
    );
}

/** Solo il contenitore: nessuna voce dell'elenco nell'HTML iniziale. */
function dci_at_render_overview_section_panel($kind, $panel, $total, $period_start_year) {
    ?>
    <dialog id="dci-at-<?php echo esc_attr($kind); ?>-sections" class="dci-at-overview-dialog dci-at-empty-sections" aria-labelledby="dci-at-<?php echo esc_attr($kind); ?>-title" data-overview-panel="<?php echo esc_attr($kind); ?>">
        <div class="dci-at-empty-sections__header">
            <h3 id="dci-at-<?php echo esc_attr($kind); ?>-title"><?php echo esc_html($panel['title']); ?> <span class="dci-at-empty-sections__badge"><?php echo esc_html(number_format_i18n($total)); ?></span></h3>
            <button type="button" class="button" data-overview-close autofocus><span class="dashicons dashicons-no-alt" aria-hidden="true"></span>Chiudi elenco</button>
        </div>
        <p><?php echo esc_html($panel['description']); ?></p>
        <p><?php echo esc_html(sprintf('Il conteggio riguarda i contenuti pubblici associati direttamente alla sezione dal 01/01/%d.', $period_start_year)); ?></p>
        <p data-overview-list-status role="status" aria-live="polite"></p>
        <div class="dci-at-empty-sections__scroll" data-overview-items tabindex="0" role="region" aria-label="Elenco delle sezioni"></div>
        <nav class="dci-at-overview-pagination" aria-label="Paginazione dell’elenco" data-overview-pagination hidden>
            <button type="button" class="button" data-overview-prev>Precedente</button>
            <span data-overview-page-label aria-live="polite"></span>
            <button type="button" class="button" data-overview-next>Successiva</button>
        </nav>
        <button type="button" class="button" data-overview-list-retry hidden>Riprova</button>
    </dialog>
    <?php
}

/** Renderizza i risultati della pagina e gli antenati necessari per orientarli nell'albero. */
function dci_at_render_overview_section_items($items, $empty_message) {
    if (empty($items)) {
        echo '<p>' . esc_html($empty_message) . '</p>';
        return;
    }
    $names = array();
    $children = array();
    $matches = array();
    foreach ($items as $section) {
        $path = $section['ancestors'];
        $path[$section['id']] = $section['name'];
        $parent = 0;
        foreach ($path as $id => $name) {
            if (!isset($names[$id])) {
                $names[$id] = $name;
                $children[$parent][] = $id;
            }
            $parent = $id;
        }
        $matches[$section['id']] = $section;
    }
    $can_manage = get_current_user_id() === 1 && current_user_can('manage_options') && current_user_can('edit_tipi_cat_amm_trasp');
    dci_at_render_overview_section_branch(0, $children, $names, $matches, $can_manage);
}

function dci_at_render_overview_section_branch($parent, $children, $names, $matches, $can_manage) {
    ?>
    <ul class="dci-at-empty-sections__list<?php echo $parent ? '' : ' dci-at-empty-sections__list--root'; ?>">
        <?php foreach ($children[$parent] as $id) : ?>
            <?php $has_children = !empty($children[$id]); ?>
            <li>
                <?php if (isset($matches[$id])) : ?>
                    <?php dci_at_render_overview_section_row($matches[$id], $can_manage, !$parent || $has_children); ?>
                <?php else : ?>
                    <strong class="dci-at-empty-sections__title dci-at-empty-sections__ancestor">
                        <span class="dashicons dashicons-category" aria-hidden="true"></span>
                        <span><?php echo esc_html($names[$id]); ?></span>
                    </strong>
                <?php endif; ?>
                <?php if ($has_children) : ?>
                    <?php dci_at_render_overview_section_branch($id, $children, $names, $matches, $can_manage); ?>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
}

function dci_at_render_overview_section_row($section, $can_manage, $is_category) {
    ?>
    <div class="dci-at-empty-sections__row">
        <div class="dci-at-empty-sections__entry">
            <strong class="dci-at-empty-sections__title">
                <span class="dashicons <?php echo $is_category ? 'dashicons-category' : 'dashicons-media-document'; ?>" aria-hidden="true"></span>
                <span><?php echo esc_html($section['name']); ?></span>
            </strong>
            <?php if ($section['description'] !== '') : ?>
                <div class="dci-at-empty-sections__description"><?php echo esc_html($section['description']); ?></div>
            <?php endif; ?>
            <?php if ($section['normativa'] !== '') : ?>
                <div class="dci-at-empty-sections__normativa"><strong>Normativa</strong> <?php echo esc_html($section['normativa']); ?></div>
            <?php endif; ?>
        </div>
        <span class="dci-at-section-published">
            <span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
            <?php echo esc_html(number_format_i18n($section['published'])); ?>
            <?php echo $section['published'] === 1 ? 'contenuto' : 'contenuti'; ?>
        </span>
        <div class="dci-at-empty-sections__actions">
            <a class="button dci-at-empty-sections__open" href="<?php echo esc_url(add_query_arg('tipi_cat_amm_trasp', $section['slug'], home_url('/'))); ?>" target="_blank" rel="noopener noreferrer">
                <span class="dashicons dashicons-external" aria-hidden="true"></span>
                Apri sezione<span class="screen-reader-text"> <?php echo esc_html($section['name']); ?> (nuova scheda)</span>
            </a>
            <?php if ($can_manage) : ?>
                <a class="button dci-at-empty-sections__manage" href="<?php echo esc_url(add_query_arg(array('taxonomy' => 'tipi_cat_amm_trasp', 'tag_ID' => $section['id'], 'post_type' => 'elemento_trasparenza'), admin_url('term.php'))); ?>">
                    <span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
                    Gestione Categoria<span class="screen-reader-text"> <?php echo esc_html($section['name']); ?></span>
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

/** Icone vettoriali locali: nessuna libreria o richiesta esterna. */
function dci_at_overview_icon($kind) {
    $paths = array(
        'blue' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'orange' => '<path d="M3 7V5a1 1 0 0 1 1-1h5l2 3h9a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V7Z"/><path d="M9 14h6"/>',
        'parent' => '<rect x="8" y="2" width="8" height="6" rx="1.5"/><path d="M12 8v5M5 16v-3h14v3"/><rect x="2" y="16" width="6" height="6" rx="1.5"/><rect x="16" y="16" width="6" height="6" rx="1.5"/>',
        'green' => '<path d="M13 2H5a1 1 0 0 0-1 1v18a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1V9l-7-7Z"/><path d="M13 2v7h7M8 15l3 3 5-5"/>',
        'recorded' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4m8-4v4M3 10h18m-13 7 3-3 2 2 3-3"/>',
        'purple' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    );
    if (isset($paths[$kind])) {
        // Il markup proviene esclusivamente dalla mappa statica sopra.
        echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[$kind] . '</svg>';
    }
}

/** Indicatori, senza dati dimostrativi o conteggi ricavati dai filtri della lista. */
function dci_at_render_overview_cards() {
    $stats = dci_at_get_transparency_overview();
    ?>
    <section id="dci-at-overview" class="dci-at-overview__statistics" aria-labelledby="dci-at-overview-stats-title" data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('dci_at_overview')); ?>" data-refresh="<?php echo dci_at_overview_needs_refresh($stats) ? '1' : '0'; ?>" data-snapshot="<?php echo is_wp_error($stats) ? '' : esc_attr(dci_at_overview_snapshot($stats)); ?>">
        <div class="dci-at-overview__section-header">
            <span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>
            <h2 id="dci-at-overview-stats-title">Statistiche del portale</h2>
            <p>Stato delle sezioni e dei contenuti dell’Amministrazione Trasparente.</p>
        </div>
        <p data-overview-status role="status" aria-live="polite" hidden></p>
        <div data-overview-content><?php dci_at_render_overview_content($stats); ?></div>
        <noscript><p>Abilita JavaScript per aggiornare il riepilogo e aprire gli elenchi.</p></noscript>
    </section>
    <?php
}

function dci_at_render_overview_chart($stats, $panels) {
    $total = $stats['visible_sections'] + $stats['hidden_sections'] + $stats['extra_sections'];
    $visible_end = $total ? 100 * $stats['visible_sections'] / $total : 0;
    $hidden_end = $total ? 100 * ($stats['visible_sections'] + $stats['hidden_sections']) / $total : 0;
    $ends = array('visible' => $visible_end, 'hidden' => $hidden_end, 'extra' => 100);
    ?>
    <section class="dci-at-overview-chart" aria-labelledby="dci-at-overview-chart-title">
        <h3 id="dci-at-overview-chart-title">Distribuzione delle sezioni</h3>
        <div class="dci-at-overview-chart__body">
            <div class="dci-at-overview-chart__pie<?php echo $total ? '' : ' is-empty'; ?>" aria-hidden="true"
                <?php if ($total) : ?>data-overview-pie<?php endif; ?>
                style="<?php echo esc_attr(sprintf('--at-visible-end: %.8F%%; --at-hidden-end: %.8F%%;', $visible_end, $hidden_end)); ?>"></div>
            <ul class="dci-at-overview-chart__legend" aria-label="Legenda del grafico">
                <?php foreach ($ends as $kind => $end) : ?>
                    <li>
                        <button type="button" class="dci-at-overview-chart__key dci-at-overview-chart__key--<?php echo esc_attr($kind); ?>"
                            data-overview-toggle="<?php echo esc_attr($kind); ?>" data-pie-end="<?php echo esc_attr(sprintf('%.8F', $end)); ?>"
                            aria-expanded="false" aria-haspopup="dialog" aria-controls="dci-at-<?php echo esc_attr($kind); ?>-sections">
                            <span class="dci-at-overview-chart__swatch" aria-hidden="true"></span>
                            <span><?php echo esc_html($panels[$kind]['title']); ?></span>
                            <strong><?php echo esc_html(number_format_i18n($stats[$kind . '_sections'])); ?></strong>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>
    <?php
}

function dci_at_render_overview_content($stats) {
    if (is_wp_error($stats)) {
        ?>
        <div class="dci-at-overview-pending">
            <span class="dashicons dashicons-clock" aria-hidden="true"></span>
            <p><strong>Ultima rilevazione delle statistiche</strong><br>Rilevazione in preparazione</p>
        </div>
        <?php
        dci_at_render_overview_stats_help(dci_at_public_start_year());
        return;
    }
    $updated = !empty($stats['last_updated_gmt']) && '0000-00-00 00:00:00' !== $stats['last_updated_gmt']
        ? strtotime($stats['last_updated_gmt'] . ' UTC') : false;
    $panels = dci_at_overview_panels($stats['period_start_year']);
    $cards = array(
        array('blue', $panels['visible']['title'], number_format_i18n($stats['visible_sections']), 'Sezioni e sottosezioni visibili della struttura', ''),
        array('orange', $panels['empty']['title'], number_format_i18n($stats['empty_sections']), 'Sezioni visibili senza sottosezioni o contenuti nel periodo', 'empty'),
        array('recorded', 'Ultima rilevazione delle statistiche', wp_date(get_option('date_format'), $stats['generated_at']), 'Ora della rilevazione · ' . wp_date(get_option('time_format'), $stats['generated_at']), ''),
        array('parent', $panels['parent']['title'], number_format_i18n($stats['parent_sections']), 'Contenuti pubblici associati direttamente nel periodo', 'parent'),
        array('green', 'Elementi pubblicati', number_format_i18n($stats['published']), 'Elementi Trasparenza e cinque tipologie personalizzate', ''),
        array('purple', 'Ultimo aggiornamento', $updated ? wp_date(get_option('date_format'), $updated) : '—', $updated ? 'Ultima modifica a un elemento pubblicato · ' . wp_date(get_option('time_format'), $updated) : 'Nessun elemento pubblicato', ''),
    );
    ?>
    <div class="dci-at-overview__stats">
        <?php dci_at_render_overview_chart($stats, $panels); ?>
        <dl class="dci-at-overview__grid" aria-label="Statistiche sui contenuti">
            <?php foreach ($cards as list($color, $title, $value, $detail, $panel_kind)) : ?>
                <div class="dci-at-overview-card dci-at-overview-card--<?php echo esc_attr($color); ?>">
                    <dt>
                        <span class="dci-at-overview-card__icon" aria-hidden="true"><?php dci_at_overview_icon($color); ?></span>
                        <?php echo esc_html($title); ?>
                    </dt>
                    <dd>
                        <?php if ($color === 'recorded') : ?>
                            <time class="dci-at-overview-card__value" datetime="<?php echo esc_attr(wp_date('c', $stats['generated_at'])); ?>"><?php echo esc_html($value); ?></time>
                        <?php else : ?>
                            <strong class="dci-at-overview-card__value"><?php echo esc_html($value); ?></strong>
                        <?php endif; ?>
                        <span class="dci-at-overview-card__detail"><?php echo esc_html($detail); ?></span>
                        <?php if ($panel_kind !== '') : ?>
                            <button type="button" class="dci-at-overview-card__toggle" data-overview-toggle="<?php echo esc_attr($panel_kind); ?>"
                                aria-expanded="false" aria-haspopup="dialog" aria-controls="dci-at-<?php echo esc_attr($panel_kind); ?>-sections">
                                Mostra elenco<span class="screen-reader-text"> <?php echo esc_html($title); ?></span>
                            </button>
                        <?php endif; ?>
                    </dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </div>
    <?php
    foreach ($panels as $kind => $panel) {
        dci_at_render_overview_section_panel($kind, $panel, $stats[$kind . '_sections'], $stats['period_start_year']);
    }
    dci_at_render_overview_stats_help($stats['period_start_year']);
}

function dci_at_render_overview_stats_help($period_start_year) {
    ?>
    <section class="dci-at-overview-help" aria-label="Come leggere le statistiche">
        <div>
            <h3><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>A cosa servono</h3>
            <p>Seleziona una fetta del grafico o una voce della legenda per consultare le sezioni corrispondenti. Gli elenchi si aprono in una finestra, con <strong><?php echo esc_html(sprintf('%d risultati per pagina', DCI_AT_OVERVIEW_PAGE_SIZE)); ?></strong>.</p>
            <p>Il conteggio per sezione parte dal <strong><?php echo esc_html(sprintf('01/01/%d', $period_start_year)); ?></strong> e comprende i contenuti pubblici associati direttamente. Le pubblicazioni delle sottosezioni compaiono nella rispettiva voce.</p>
        </div>
        <div>
            <h3><span class="dashicons dashicons-update" aria-hidden="true"></span>Quando si aggiornano</h3>
            <p>All’apertura del pannello il riepilogo si aggiorna se sono trascorsi <strong>15 minuti</strong> dall’ultima rilevazione oppure se sono stati modificati contenuti, categorie o impostazioni rilevanti. Se nessuno consulta il pannello, non vengono eseguiti ricalcoli.</p>
            <p>Durante l’aggiornamento resta visibile l’ultimo risultato disponibile, conservato per un massimo di <strong>24 ore</strong>. Puoi richiedere la verifica con <strong>Aggiorna statistiche</strong>: se i dati sono ancora aggiornati, vengono riutilizzati.</p>
        </div>
        <p class="dci-at-overview-help__scope"><strong>Cosa viene conteggiato:</strong> gli Elementi Trasparenza pubblicati e i contenuti pubblicati di Atti di concessione, Bandi di gara, Titolari di incarichi, Incarichi dirigenziali e Incarichi conferiti e autorizzati. I collegamenti esterni, gli obblighi non applicabili e le altre gestioni dedicate non vengono segnalati come sezioni vuote.</p>
    </section>
    <?php
}

/** Una sola invalidazione a fine richiesta, anche in caso di operazioni massive. */
function dci_at_overview_mark_dirty() {
    add_action('shutdown', 'dci_at_overview_flush_cache', 100);
}
function dci_at_overview_flush_cache() {
    // Conserva l'ultimo risultato leggibile e segnala la necessità di aggiornarlo.
    update_option('dci_at_overview_revision_v13', wp_generate_uuid4(), false);
}
foreach (dci_at_overview_post_types() as $dci_overview_type) {
    add_action('save_post_' . $dci_overview_type, 'dci_at_overview_mark_dirty');
}
unset($dci_overview_type);

function dci_at_overview_deleted_post($post_id, $post) {
    if ($post && in_array($post->post_type, dci_at_overview_post_types(), true)) {
        dci_at_overview_mark_dirty();
    }
}
add_action('deleted_post', 'dci_at_overview_deleted_post', 10, 2);

function dci_at_overview_term_changed($term_id, $tt_id, $taxonomy) {
    if ('tipi_cat_amm_trasp' === $taxonomy) {
        dci_at_overview_mark_dirty();
    }
}
add_action('created_term', 'dci_at_overview_term_changed', 10, 3);
add_action('edited_term', 'dci_at_overview_term_changed', 10, 3);
add_action('delete_term', 'dci_at_overview_term_changed', 10, 3);

function dci_at_overview_relationship_changed($object_id, $tt_ids, $taxonomy) {
    if ('tipi_cat_amm_trasp' === $taxonomy) {
        dci_at_overview_mark_dirty();
    }
}
add_action('added_term_relationship', 'dci_at_overview_relationship_changed', 10, 3);
add_action('deleted_term_relationships', 'dci_at_overview_relationship_changed', 10, 3);

function dci_at_overview_meta_changed($meta_id, $term_id, $key) {
    if (in_array($key, array('visualizza_elemento', 'term_url', 'obbligo_non_applicabile', 'normativa', 'ordinamento'), true)) {
        dci_at_overview_mark_dirty();
    }
}
add_action('added_term_meta', 'dci_at_overview_meta_changed', 10, 3);
add_action('updated_term_meta', 'dci_at_overview_meta_changed', 10, 3);
add_action('deleted_term_meta', 'dci_at_overview_meta_changed', 10, 3);

function dci_at_overview_post_meta_changed($meta_id, $post_id, $key) {
    if ('_dci_incarico_dirigenziale_sezione_pubblicazione' === $key) {
        dci_at_overview_mark_dirty();
    }
}
add_action('added_post_meta', 'dci_at_overview_post_meta_changed', 10, 3);
add_action('updated_post_meta', 'dci_at_overview_post_meta_changed', 10, 3);
add_action('deleted_post_meta', 'dci_at_overview_post_meta_changed', 10, 3);

function dci_at_overview_options_changed($option) {
    if (in_array(strtolower((string) $option), array('trasparenza', 'dci_options'), true)) {
        dci_at_overview_mark_dirty();
    }
}
add_action('added_option', 'dci_at_overview_options_changed');
add_action('updated_option', 'dci_at_overview_options_changed');
add_action('deleted_option', 'dci_at_overview_options_changed');

add_action('admin_enqueue_scripts', 'dci_at_overview_assets');
function dci_at_overview_assets() {
    $screen = get_current_screen();
    if (!$screen || 'edit-elemento_trasparenza' !== $screen->id) {
        return;
    }
    $path = get_template_directory() . '/inc/admin-js/trasparenza-overview.js';
    wp_enqueue_script('dci-at-overview', get_template_directory_uri() . '/inc/admin-js/trasparenza-overview.js', array(), filemtime($path), true);
}
