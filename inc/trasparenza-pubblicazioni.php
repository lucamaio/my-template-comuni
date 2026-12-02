<?php

if (!defined('ABSPATH')) {
    exit;
}

const DCI_AT_SECTION_KEEP = 'mostra_elementi_oltre_cinque_anni';
const DCI_AT_SECTION_REFERENCE_YEAR = 'gestione_anno_di_riferimento';
const DCI_AT_POST_KEEP = '_dci_elemento_trasparenza_mantieni_visibile_oltre_cinque_anni';
const DCI_AT_POST_REFERENCE_YEAR = '_dci_elemento_trasparenza_anno_di_riferimento';

function dci_at_public_start_year() {
    return (int) wp_date('Y') - 5;
}

function dci_at_section_flag($term, $key) {
    return $term instanceof WP_Term && $term->taxonomy === 'tipi_cat_amm_trasp'
        && '1' === get_term_meta($term->term_id, $key, true);
}

/** Risolve le sezioni dedicate omonime seguendo il percorso della mappa. */
function dci_at_get_mapped_section($name) {
    static $resolved = [];
    if (array_key_exists($name, $resolved)) {
        return $resolved[$name];
    }

    $terms = get_terms(['taxonomy' => 'tipi_cat_amm_trasp', 'name' => $name, 'hide_empty' => false]);
    if (is_wp_error($terms) || count($terms) <= 1) {
        return $resolved[$name] = $terms && !is_wp_error($terms) ? reset($terms) : null;
    }

    $find_path = static function ($items, $prefix = []) use (&$find_path, $name) {
        foreach ($items as $key => $children) {
            $label = is_int($key) ? $children : $key;
            $path = array_merge($prefix, [$label]);
            if ($label === $name) {
                return $path;
            }
            if (is_array($children) && ($match = $find_path($children, $path))) {
                return $match;
            }
        }
        return [];
    };

    $path = $find_path(dci_tipi_cat_amm_trasp_array());
    foreach ($terms as $term) {
        if (mb_strtolower(implode(' > ', array_map('dci_normalize_tipi_cat_amm_trasp_admin_name', $path)))
            === dci_get_tipi_cat_amm_trasp_term_path($term)) {
            return $resolved[$name] = $term;
        }
    }
    return $resolved[$name] = null;
}

function dci_at_is_mapped_section(WP_Term $term) {
    $mapped = dci_at_get_mapped_section($term->name);
    return $mapped && (int) $mapped->term_id === (int) $term->term_id;
}

function dci_at_parse_year($value) {
    return (is_int($value) || is_string($value)) && preg_match('/^[1-9][0-9]{3}$/D', (string) $value)
        ? (int) $value
        : 0;
}

function dci_at_terms_require_reference_year($terms) {
    foreach (is_array($terms) ? $terms : [] as $term) {
        if (dci_at_section_flag($term, DCI_AT_SECTION_REFERENCE_YEAR)) {
            return true;
        }
    }
    return false;
}

function dci_at_reference_year_required_message() {
    return __('Inserisci un anno di riferimento a quattro cifre per la categoria selezionata.', 'design_comuni_italia');
}

function dci_at_effective_year($post) {
    $reference_year = $post->post_type === 'elemento_trasparenza'
        ? dci_at_parse_year(get_post_meta($post->ID, DCI_AT_POST_REFERENCE_YEAR, true))
        : 0;

    return $reference_year ?: (int) substr($post->post_date, 0, 4);
}

function dci_at_can_read_result($post) {
    return $post->post_status === 'publish' && $post->post_password === ''
        && dci_members_can_user_view_post(get_current_user_id(), $post->ID);
}

/**
 * A hidden menu category is not an access restriction. A published document
 * remains directly readable if any assigned category explicitly retains it.
 * Membership restrictions and the archive capability remain independent.
 */
function dci_at_can_access_single_publication(WP_Post $post) {
    if ($post->post_type !== 'elemento_trasparenza'
        || !dci_members_can_user_view_post(get_current_user_id(), $post->ID)) {
        return false;
    }
    if ($post->post_status !== 'publish' || post_password_required($post)) {
        return false;
    }
    if (dci_user_can_view_trasparenza_archive()
        || $post->post_date >= dci_at_public_start_year() . '-01-01 00:00:00'
        || in_array(get_post_meta($post->ID, DCI_AT_POST_KEEP, true), ['1', 'on'], true)) {
        return true;
    }
    $terms = get_the_terms($post->ID, 'tipi_cat_amm_trasp');
    foreach (is_array($terms) ? $terms : [] as $term) {
        if (dci_at_section_flag($term, DCI_AT_SECTION_KEEP)) {
            return true;
        }
    }
    return false;
}

add_action('template_redirect', 'dci_at_guard_single_publication', 0);
function dci_at_guard_single_publication() {
    if (!is_singular('elemento_trasparenza')) {
        return;
    }
    $post = get_queried_object();
    if (!$post instanceof WP_Post) {
        return;
    }
    // Preserve native editorial previews, not ordinary public permalinks.
    if (is_preview() && is_user_logged_in() && current_user_can('edit_post', $post->ID)) {
        nocache_headers();
        return;
    }
    if (dci_at_can_access_single_publication($post)) {
        if (is_user_logged_in() || $post->post_password !== '') {
            nocache_headers();
        }
        return;
    }
    // Do not emit the original template or its automatic attachment redirect.
    nocache_headers();
    wp_die(esc_html__('Contenuto non disponibile.', 'design_comuni_italia'), '', ['response' => 404]);
}

/**
 * Members content restrictions: evaluate only the non-hierarchical standard
 * transparency posts with explicit restriction metadata, not every publication.
 * Reuse the actual plugin's permission decision rather than matching roles in SQL.
 */
function dci_at_members_denied_ids() {
    if (!function_exists('members_can_user_view_post')) {
        return [];
    }
    global $wpdb;
    static $memo = [];
    $user_id = get_current_user_id();
    $key = $user_id . '|' . wp_cache_get_last_changed('posts');
    if (!array_key_exists($key, $memo)) {
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT p.ID FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = %s AND p.post_type = %s AND p.post_status = %s",
            '_members_access_role', 'elemento_trasparenza', 'publish'
        ));
        $denied = [];
        foreach ($ids as $id) {
            if (!dci_members_can_user_view_post($user_id, (int) $id)) {
                $denied[] = (int) $id;
            }
        }
        $memo[$key] = $denied;
    }
    return $memo[$key];
}

/** Empty and zero are the explicit "all years" choices. */
function dci_at_year_filter_requested($value) {
    return !in_array($value, ['', '0', 0, null], true);
}

function dci_at_section_order($order) {
    $orders = [
        'data_desc'       => ['orderby' => 'date', 'order' => 'DESC'],
        'data_asc'        => ['orderby' => 'date', 'order' => 'ASC'],
        'alfabetico_asc'  => ['orderby' => 'title', 'order' => 'ASC'],
        'alfabetico_desc' => ['orderby' => 'title', 'order' => 'DESC'],
    ];

    return $orders[$order] ?? $orders['data_desc'];
}

function dci_at_section_query_args(WP_Term $term, $year = 0) {
    return [
        'post_type'                 => 'elemento_trasparenza',
        'post_status'               => 'publish',
        'has_password'              => false,
        'ignore_sticky_posts'       => true,
        'tax_query'                 => [[
            'taxonomy'         => 'tipi_cat_amm_trasp',
            'field'            => 'term_id',
            'terms'            => [(int) $term->term_id],
            'include_children' => false,
        ]],
        'dci_at_publications'       => 'public',
        'dci_at_section_keeps_all'  => dci_at_section_flag($term, DCI_AT_SECTION_KEEP),
        'dci_at_reference_year'     => dci_at_section_flag($term, DCI_AT_SECTION_REFERENCE_YEAR),
        'dci_at_year'               => $year,
    ];
}

function dci_at_custom_section_query_args($year = 0) {
    $term = get_queried_object();

    return [
        'post_status'              => 'publish',
        'has_password'             => false,
        'dci_at_publications'      => 'public',
        'dci_at_section_keeps_all' => dci_at_section_flag($term, DCI_AT_SECTION_KEEP),
        'dci_at_sort_year'         => dci_at_section_flag($term, DCI_AT_SECTION_REFERENCE_YEAR),
        'dci_at_year'              => $year,
    ];
}

function dci_at_query_years($args) {
    // Con fields=ids, WP_Query restituisce la prima colonna, qui proiettata sull'anno.
    $query = new WP_Query(array_merge($args, [
        'fields'            => 'ids',
        'posts_per_page'    => -1,
        'no_found_rows'     => true,
        'dci_at_list_years' => true,
    ]));

    return array_map('intval', $query->posts);
}

function dci_at_section_years(WP_Term $term) {
    static $years_by_term = [];

    if (!isset($years_by_term[$term->term_id])) {
        $args = dci_at_section_query_args($term);
        $years = dci_at_query_years($args);
        if (!$args['dci_at_reference_year']) {
            $current_year = (int) wp_date('Y');
            $years = array_values(array_unique(array_merge(range($current_year, dci_at_public_start_year()), $years)));
            rsort($years, SORT_NUMERIC);
        }
        $years_by_term[$term->term_id] = $years;
    }

    return $years_by_term[$term->term_id];
}

function dci_at_selected_section_year(WP_Term $term, $value) {
    $year = dci_at_parse_year($value);
    return $year && in_array($year, dci_at_section_years($term), true) ? $year : 0;
}

function dci_at_section_request_args(WP_Term $term) {
    $raw_year = $_GET['anno'] ?? '';
    $year = dci_at_selected_section_year($term, $raw_year);
    $args = dci_at_section_query_args($term, $year);
    $args['dci_at_invalid_year'] = dci_at_year_filter_requested($raw_year) && !$year;
    $args['s'] = isset($_GET['search']) && is_string($_GET['search']) ? dci_removeslashes($_GET['search']) : '';
    $args['posts_per_page'] = dci_sanitize_posts_per_page($_GET['max_posts'] ?? 10, 10, 50);
    $args['dci_at_sort_year'] = $args['dci_at_reference_year'];

    return $args + dci_at_section_order(is_string($_GET['order_type'] ?? null) ? $_GET['order_type'] : 'data_desc');
}

function dci_at_searchable_section($term) {
    while ($term instanceof WP_Term) {
        if ('0' === get_term_meta($term->term_id, 'visualizza_elemento', true)) {
            return false;
        }
        if (!$term->parent) {
            return true;
        }
        $term = get_term($term->parent, 'tipi_cat_amm_trasp');
    }
    return false;
}

function dci_at_search_exception_term_ids() {
    $terms = get_terms([
        'taxonomy'   => 'tipi_cat_amm_trasp',
        'hide_empty' => false,
        'meta_key'   => DCI_AT_SECTION_KEEP,
        'meta_value' => '1',
    ]);

    $ids = [];
    foreach (is_wp_error($terms) ? [] : $terms as $term) {
        if (dci_at_searchable_section($term) && trim((string) get_term_meta($term->term_id, 'term_url', true)) === '') {
            $ids[] = (int) $term->term_id;
        }
    }
    return $ids;
}

/** Relazioni dirette, senza unire righe che altererebbero conteggi e paginazione. */
function dci_at_assigned_to_terms_sql($term_ids) {
    global $wpdb;

    $ids = implode(',', array_map('absint', $term_ids));
    return "EXISTS (
        SELECT 1 FROM {$wpdb->term_relationships} AS at_rel
        INNER JOIN {$wpdb->term_taxonomy} AS at_tax ON at_tax.term_taxonomy_id = at_rel.term_taxonomy_id
        WHERE at_rel.object_id = {$wpdb->posts}.ID AND at_tax.taxonomy = 'tipi_cat_amm_trasp'
        AND at_tax.term_id IN ($ids)
    )";
}

/** Mantiene il periodo ordinario separato dall'anno utilizzato per consultare i contenuti. */
add_filter('posts_clauses', 'dci_at_publication_clauses', 10, 2);
function dci_at_publication_clauses($clauses, WP_Query $query) {
    global $wpdb;

    $visibility = $query->get('dci_at_publications');
    if (!$visibility) {
        return $clauses;
    }

    $posts = $wpdb->posts;
    if ($query->get('dci_at_invalid_year')) {
        $clauses['where'] .= ' AND 1=0';
    }
    $types = (array) $query->get('post_type');
    if (array_intersect(['elemento_trasparenza', 'any'], $types)) {
        $denied_ids = dci_at_members_denied_ids();
        if ($denied_ids) {
            $clauses['where'] .= " AND {$posts}.ID NOT IN (" . implode(',', $denied_ids) . ')';
        }
    }
    $search_section = (int) $query->get('dci_at_search_section');
    if ($search_section) {
        $matches = "({$posts}.post_type = 'elemento_trasparenza' AND " . dci_at_assigned_to_terms_sql([$search_section]) . ')';
        $custom_sections = $query->get('dci_at_search_custom_sections');
        if ($custom_sections) {
            $matches .= ' OR ' . dci_at_custom_sections_sql($custom_sections);
        }
        $clauses['where'] .= " AND ($matches)";
    }
    $reference_year = $query->get('dci_at_reference_year');
    $year_sql = "YEAR({$posts}.post_date)";
    if ($reference_year) {
        $year_sql = $wpdb->prepare("COALESCE((
            SELECT CASE WHEN at_year.meta_value REGEXP '^[1-9][0-9]{3}$' THEN CAST(at_year.meta_value AS UNSIGNED) END
            FROM {$wpdb->postmeta} AS at_year
            WHERE {$posts}.post_type = 'elemento_trasparenza' AND at_year.post_id = {$posts}.ID
            AND at_year.meta_key = %s
            ORDER BY at_year.meta_id ASC LIMIT 1
        ), $year_sql)", DCI_AT_POST_REFERENCE_YEAR);
    }

    $year = (int) $query->get('dci_at_year');
    if ($year) {
        if ($reference_year) {
            $clauses['where'] .= $wpdb->prepare(" AND $year_sql = %d", $year);
        } else {
            $clauses['where'] .= $wpdb->prepare(" AND {$posts}.post_date BETWEEN %s AND %s",
                sprintf('%04d-01-01 00:00:00', $year), sprintf('%04d-12-31 23:59:59', $year));
        }
    }

    if ($visibility !== 'all') {
        $public = $query->get('dci_at_section_keeps_all') ? '1=1' : $wpdb->prepare(
            "({$posts}.post_date >= %s OR ({$posts}.post_type = 'elemento_trasparenza' AND EXISTS (
                SELECT 1 FROM {$wpdb->postmeta} AS at_keep
                WHERE at_keep.post_id = {$posts}.ID AND at_keep.meta_key = %s AND at_keep.meta_value IN ('1', 'on')
            )))",
            dci_at_public_start_year() . '-01-01', DCI_AT_POST_KEEP
        );
        $exception_terms = $query->get('dci_at_search_exception_terms');
        if ($exception_terms) {
            $public .= " OR ({$posts}.post_type = 'elemento_trasparenza' AND " . dci_at_assigned_to_terms_sql($exception_terms) . ')';
        }
        $custom_exceptions = $query->get('dci_at_search_custom_exceptions');
        if ($custom_exceptions) {
            $public .= ' OR ' . dci_at_custom_sections_sql($custom_exceptions);
        }
        if ($query->get('dci_at_mixed_search')) {
            $public .= " OR {$posts}.post_type <> 'elemento_trasparenza'";
        }
        $clauses['where'] .= ' AND ' . ($visibility === 'archive' ? 'NOT ' : '') . "($public)";
    }

    if ($query->get('dci_at_list_years')) {
        $clauses['fields'] = "$year_sql AS dci_at_year";
        $clauses['where'] .= " AND $year_sql > 0";
        $clauses['distinct'] = 'DISTINCT';
        $clauses['groupby'] = '';
        $clauses['orderby'] = 'dci_at_year DESC';
    } elseif ($query->get('dci_at_sort_year')) {
        $clauses['orderby'] = "$year_sql DESC" . (!empty($clauses['orderby']) ? ', ' . $clauses['orderby'] : '');
        if (!is_array($query->get('orderby'))) {
            $clauses['orderby'] .= ", {$posts}.ID DESC";
        }
    }

    return $clauses;
}

/** Condizione per le sezioni che usano un tipo di contenuto dedicato. */
function dci_at_custom_sections_sql($sections) {
    global $wpdb;

    $conditions = [];
    foreach ($sections as $post_type => $section_keys) {
        $condition = $wpdb->prepare("{$wpdb->posts}.post_type = %s", $post_type);
        if ($section_keys) {
            $placeholders = implode(',', array_fill(0, count($section_keys), '%s'));
            $condition .= $wpdb->prepare(" AND EXISTS (
                SELECT 1 FROM {$wpdb->postmeta} AS at_section
                WHERE at_section.post_id = {$wpdb->posts}.ID
                AND at_section.meta_key = '_dci_incarico_dirigenziale_sezione_pubblicazione'
                AND at_section.meta_value IN ($placeholders)
            )", $section_keys);
        }
        $conditions[] = "($condition)";
    }

    return '(' . implode(' OR ', $conditions) . ')';
}

/** Lo storico autorizzato condivide la paginazione con l'elenco pubblico. */
function dci_at_section_shows_archive($args) {
    return empty($args['dci_at_invalid_year']) && !$args['dci_at_section_keeps_all']
        && !$args['dci_at_year'] && dci_user_can_view_trasparenza_archive();
}

function dci_at_open_year_group($post, &$previous_year) {
    $year = dci_at_effective_year($post);
    if ($year === $previous_year) {
        return;
    }

    dci_at_close_year_group($previous_year);
    $previous_year = $year;
    ?>
    <section class="dci-at-year-group" aria-label="<?php echo esc_attr(sprintf(__('Anno di riferimento %s', 'design_comuni_italia'), $year)); ?>">
        <h4 class="dci-at-year-group__heading">
            <span class="dci-at-year-group__label"><?php esc_html_e('Anno di riferimento', 'design_comuni_italia'); ?></span>
            <span class="dci-at-year-group__year"><?php echo esc_html($year); ?></span>
        </h4>
        <div class="dci-at-year-group__items">
    <?php
}

function dci_at_close_year_group(&$previous_year) {
    if ($previous_year !== null) {
        echo '</div></section>';
        $previous_year = null;
    }
}

add_action('wp_enqueue_scripts', 'dci_at_enqueue_year_group_style');
function dci_at_enqueue_year_group_style() {
    if (is_tax('tipi_cat_amm_trasp') || is_page_template('page-templates/amministrazione-trasparente.php')) {
        $path = '/assets/css/trasparenza-annualita.css';
        wp_enqueue_style('dci-at-year-groups', get_template_directory_uri() . $path, [], filemtime(get_template_directory() . $path));
    }
}

/** Invalida anche gli elenchi letti direttamente dai metadati, fuori da save_post. */
function dci_at_publication_meta_changed($meta_id, $object_id, $key) {
    if (in_array($key, [DCI_AT_POST_KEEP, DCI_AT_POST_REFERENCE_YEAR, DCI_AT_SECTION_KEEP, DCI_AT_SECTION_REFERENCE_YEAR, '_members_access_role'], true)) {
        wp_cache_set('last_changed', microtime(), 'posts');
        dci_bump_async_template_parts_cache_version();
    }
}

foreach (['added', 'updated', 'deleted'] as $dci_at_meta_action) {
    add_action($dci_at_meta_action . '_post_meta', 'dci_at_publication_meta_changed', 10, 3);
    add_action($dci_at_meta_action . '_term_meta', 'dci_at_publication_meta_changed', 10, 3);
}
