<?php
/** Run with wp eval-file on a clean, isolated site with the theme active. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit(1);
}

function psr_at_check($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "OK: $message\n";
}

function psr_at_term($name, $parent = 0) {
    $result = wp_insert_term($name, 'tipi_cat_amm_trasp', ['parent' => $parent]);
    if (is_wp_error($result)) {
        throw new RuntimeException($result->get_error_message());
    }
    return get_term($result['term_id']);
}

function psr_at_post($title, $year, $terms, $attributes = []) {
    global $token;
    $post_id = wp_insert_post($attributes + [
        'post_title' => 'AT smoke ' . $title . ' ' . $token,
        'post_type' => 'elemento_trasparenza',
        'post_status' => 'publish',
        'post_date' => sprintf('%04d-01-02 12:00:00', $year),
    ], true);
    if (is_wp_error($post_id) || !$post_id) {
        throw new RuntimeException(is_wp_error($post_id) ? $post_id->get_error_message() : 'Missing post ID');
    }
    wp_set_object_terms($post_id, $terms, 'tipi_cat_amm_trasp');
    return $post_id;
}

function psr_at_results($args) {
    $query = new WP_Query($args + ['fields' => 'ids', 'posts_per_page' => -1]);
    return $query->posts;
}

function psr_at_global_search($filters) {
    $_GET = $filters;
    require get_template_directory() . '/template-parts/amministrazione-trasparente/search.php';
    $_GET = [];
    return [$at_search_query ? wp_list_pluck($at_search_query->posts, 'ID') : [], $at_search_years];
}

class PsrAtAjaxResponse extends RuntimeException {}
function psr_at_async_list($term, $query_string) {
    $_POST = [
        'template_key' => 'trasparenza-risultati-paginati',
        'term_id' => (string) $term->term_id,
        'taxonomy' => $term->taxonomy,
        'query_string' => $query_string,
    ];
    $handler = static function () {
        return static function () { throw new PsrAtAjaxResponse(); };
    };
    add_filter('wp_doing_ajax', '__return_true');
    add_filter('wp_die_ajax_handler', $handler);
    ob_start();
    try {
        dci_load_template_part_ajax();
    } catch (PsrAtAjaxResponse $response) {
        return json_decode(ob_get_contents(), true);
    } finally {
        ob_end_clean();
        remove_filter('wp_die_ajax_handler', $handler);
        remove_filter('wp_doing_ajax', '__return_true');
        $_GET = $_POST = [];
    }
}

// The isolated CI site has no Members plugin; simulate its public permission API.
if (!function_exists('members_can_user_view_post')) {
    function members_can_user_view_post($user_id, $post_id) {
        return !in_array((int) $post_id, $GLOBALS['psr_at_denied_posts'] ?? [], true);
    }
}

$admin = get_users(['role' => 'administrator', 'number' => 1])[0];
wp_set_current_user($admin->ID);
$editor = new WP_User(wp_insert_user([
    'user_login' => 'at-smoke-' . wp_generate_password(8, false),
    'user_pass' => wp_generate_password(),
    'role' => 'editor',
]));
$editor->add_cap('edit_elementi_trasparenza');
$editor->add_cap('edit_published_elementi_trasparenza');

global $token;
$token = wp_generate_password(6, false);
$standard = psr_at_term('Standard ' . $token);
$exception = psr_at_term('Eccezione ' . $token, $standard->term_id);
$sibling = psr_at_term('Sottosezione ' . $token, $exception->term_id);
$year_section = psr_at_term('Annualità ' . $token);
psr_at_check(!dci_at_section_flag($standard, DCI_AT_SECTION_KEEP), 'New terms default to ordinary publication');
$_POST = ['dci_tipi_cat_amm_trasp_meta_form' => '1', 'visualizza_elemento' => '1', DCI_AT_SECTION_KEEP => '1'];
wp_update_term($exception->term_id, 'tipi_cat_amm_trasp', ['name' => $exception->name]);
$_POST = ['dci_tipi_cat_amm_trasp_meta_form' => '1', 'visualizza_elemento' => '1', DCI_AT_SECTION_REFERENCE_YEAR => '1'];
wp_update_term($year_section->term_id, 'tipi_cat_amm_trasp', ['name' => $year_section->name]);
$_POST = [];
psr_at_check(dci_at_section_flag($exception, DCI_AT_SECTION_KEEP)
    && dci_at_section_flag($year_section, DCI_AT_SECTION_REFERENCE_YEAR), 'Both term fields are saved through WordPress term editing');

// Read-only lookup must find empty and hidden terms, without creating or changing any.
$lookup_count_before = wp_count_terms(['taxonomy'=>'tipi_cat_amm_trasp','hide_empty'=>false]);
$lookup_priority_before = has_filter('terms_clauses','dci_filter_tipi_cat_amm_trasp_admin_terms');
$lookup = dci_at_lookup_matches(dci_at_lookup_all_terms(), $exception->name);
psr_at_check(count($lookup) === 1 && $lookup[0]['exact'] && (int) $lookup[0]['term']->term_id === (int) $exception->term_id, 'Exact lookup finds empty category');
$lookup_path = dci_at_lookup_matches(dci_at_lookup_all_terms(), $standard->name . ' > ' . $exception->name);
psr_at_check(count($lookup_path) === 1 && $lookup_path[0]['exact'], 'Lookup resolves hierarchical path');
psr_at_check(dci_at_lookup_matches(dci_at_lookup_all_terms(), 'nonexistent-' . $token) === [], 'Lookup reports missing category');
update_term_meta($exception->term_id, 'visualizza_elemento', '0');
$_GET = ['dci_at_lookup'=>$exception->name];
ob_start(); dci_at_render_existing_term_lookup(); $lookup_html = ob_get_clean();
psr_at_check(strpos($lookup_html, 'Nascosta') !== false && strpos($lookup_html, 'Apri voce') !== false
    && get_term_meta($exception->term_id, 'visualizza_elemento', true) === '0', 'Lookup displays hidden category without changing it');
wp_set_current_user(0);
ob_start(); dci_at_render_existing_term_lookup(); $lookup_denied = ob_get_clean();
psr_at_check($lookup_denied === '', 'Lookup requires category management permission');
wp_set_current_user($admin->ID);
update_term_meta($exception->term_id, 'visualizza_elemento', '1');
$_GET = [];
psr_at_check(wp_count_terms(['taxonomy'=>'tipi_cat_amm_trasp','hide_empty'=>false]) === $lookup_count_before
    && has_filter('terms_clauses','dci_filter_tipi_cat_amm_trasp_admin_terms') === $lookup_priority_before, 'Lookup does not create terms or leave filters modified');

$start_year = dci_at_public_start_year();
$old_year = $start_year - 2;
$current_year = $start_year + 5;
$old = psr_at_post('shared old', $old_year, [$standard->term_id, $exception->term_id]);
$child_old = psr_at_post('child old', $old_year, [$sibling->term_id]);
$archived = psr_at_post('archive only', $old_year, [$standard->term_id, $year_section->term_id]);
$keep = psr_at_post('item exception', $old_year, [$standard->term_id], ['post_author' => $editor->ID]);
$recent = psr_at_post('publication boundary', $start_year, [$standard->term_id, $year_section->term_id], [
    'post_date' => "$start_year-01-01 00:00:00",
]);
$reference_old = psr_at_post('alpha reference', $current_year - 1, [$year_section->term_id]);
$reference_second = psr_at_post('beta reference', $current_year - 1, [$year_section->term_id]);
$draft = psr_at_post('draft exception', $old_year, [$exception->term_id], ['post_status' => 'draft']);
$password = psr_at_post('password exception', $old_year, [$exception->term_id], ['post_password' => 'smoke']);

dci_add_elemento_trasparenza_metaboxes();
$box = cmb2_get_metabox('_dci_elemento_trasparenza_box_extra');
$section_box = cmb2_get_metabox('_dci_elemento_trasparenza_box_sezione_post');
psr_at_check(isset($box->prop('fields')[DCI_AT_POST_KEEP]), 'Administrator can see the item checkbox');
psr_at_check(!get_post_meta($keep, DCI_AT_POST_KEEP, true), 'Item checkbox defaults to false');
$box->save_fields($keep, 'post', [DCI_AT_POST_KEEP => 'on']);
$category_field = '_dci_elemento_trasparenza_tipo_cat_amm_trasp';
$section_box->save_fields($reference_old, 'post', [$category_field => $year_section->slug, DCI_AT_POST_REFERENCE_YEAR => (string) $old_year]);
$section_box->save_fields($reference_second, 'post', [$category_field => $year_section->slug, DCI_AT_POST_REFERENCE_YEAR => (string) $old_year]);
update_post_meta($archived, DCI_AT_POST_REFERENCE_YEAR, $current_year);
psr_at_check(get_post_meta($keep, DCI_AT_POST_KEEP, true) === 'on', 'CMB2 saves the administrator checkbox');

wp_set_current_user($editor->ID);
CMB2_Boxes::remove('_dci_elemento_trasparenza_box_extra');
dci_add_elemento_trasparenza_metaboxes();
$editor_box = cmb2_get_metabox('_dci_elemento_trasparenza_box_extra');
psr_at_check(!isset($editor_box->prop('fields')[DCI_AT_POST_KEEP])
    && current_user_can('edit_post', $keep)
    && !current_user_can('edit_post_meta', $keep, DCI_AT_POST_KEEP), 'Editor can edit the post but cannot see or edit its exception');
psr_at_check(!delete_post_meta($keep, DCI_AT_POST_KEEP) && !update_post_meta($recent, DCI_AT_POST_KEEP, 'on'),
    'Server blocks writes and removal of the exception from a lower-privilege user');
$editor_box->save_fields($reference_second, 'post', [DCI_AT_POST_KEEP => 'on']);
$section_box->save_fields($reference_second, 'post', [$category_field => $year_section->slug, DCI_AT_POST_REFERENCE_YEAR => '202.6']);
psr_at_check(get_post_meta($reference_second, DCI_AT_POST_REFERENCE_YEAR, true) === (string) $old_year
    && !get_post_meta($reference_second, DCI_AT_POST_KEEP, true), 'Forged box fields cannot set the checkbox or corrupt the year');
$section_box->save_fields($password, 'post', [$category_field => $exception->slug, DCI_AT_POST_REFERENCE_YEAR => '2024']);
$section_box->save_fields($password, 'post', [$category_field => $exception->slug, DCI_AT_POST_REFERENCE_YEAR => '']);
psr_at_check(!metadata_exists('post', $password, DCI_AT_POST_REFERENCE_YEAR), 'Clearing the reference year removes the stored value');

wp_set_current_user(0);
psr_at_check(psr_at_results(dci_at_section_query_args($exception)) === [$old], 'Section exception admits the old publication, excluding drafts and password-protected posts');
psr_at_check(psr_at_results(dci_at_section_query_args($standard)) === [$recent, $keep], 'Ordinary section admits the boundary date and individual exception, independent of other assignments');
psr_at_check(psr_at_results(dci_at_section_query_args($sibling)) === [], 'A parent exception does not change a subsection');
psr_at_check(!dci_at_can_access_single_publication(get_post($archived))
    && !dci_at_can_access_single_publication(get_post($draft))
    && !dci_at_can_access_single_publication(get_post($password)), 'Direct access excludes ordinary archive, drafts and password-protected content');
psr_at_check(dci_at_can_access_single_publication(get_post($old))
    && dci_at_can_access_single_publication(get_post($keep))
    && dci_at_can_access_single_publication(get_post($recent)), 'Direct access retains both publication exceptions and recent content');
update_term_meta($exception->term_id, 'visualizza_elemento', '0');
psr_at_check(dci_at_can_access_single_publication(get_post($old)), 'Hidden category remains directly usable');
update_term_meta($exception->term_id, 'visualizza_elemento', '1');
foreach (['1900', '202.6', ['2026']] as $invalid_year) {
    $_GET = ['anno' => $invalid_year];
    $invalid_args = dci_at_section_request_args($standard);
    psr_at_check($invalid_args['dci_at_invalid_year'] && psr_at_results($invalid_args) === [], 'Invalid annual filter never widens the result set');
}
$_GET = ['anno' => '0'];
psr_at_check(!dci_at_section_request_args($standard)['dci_at_invalid_year'], 'Explicit all-years selection remains available');
$_GET = [];
$GLOBALS['psr_at_denied_posts'] = [$recent];
update_post_meta($recent, '_members_access_role', 'administrator');
$filtered_members = new WP_Query(dci_at_section_query_args($standard) + ['fields'=>'ids','posts_per_page'=>1]);
psr_at_check($filtered_members->posts === [$keep] && $filtered_members->found_posts === 1
    && !dci_at_can_access_single_publication(get_post($recent)), 'Restricted content excluded before counting, paging and direct access');
$GLOBALS['psr_at_denied_posts'] = [];
delete_post_meta($recent, '_members_access_role');
psr_at_check(dci_at_section_years($year_section) === [$start_year, $old_year]
    && !metadata_exists('post', $recent, DCI_AT_POST_REFERENCE_YEAR), 'Annual selector combines stored years and publication dates without writing fallback values');
psr_at_check(in_array($old_year, dci_at_section_years($exception), true), 'An older publication year is selectable on a section with the exception');

$_GET = ['order_type' => 'alfabetico_desc', 'max_posts' => '1'];
$args = dci_at_section_request_args($year_section);
$first = new WP_Query($args + ['fields' => 'ids', 'paged' => 1]);
$second = new WP_Query($args + ['fields' => 'ids', 'paged' => 2]);
$third = new WP_Query($args + ['fields' => 'ids', 'paged' => 3]);
psr_at_check($first->posts === [$recent] && $second->posts === [$reference_second] && $third->posts === [$reference_old]
    && $first->found_posts === 3 && $first->max_num_pages === 3, 'Pagination orders by descending reference year with the selected order within a year');

$main = new WP_Query();
$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'] = $main;
$_GET['anno'] = (string) $old_year;
$main->query(['tipi_cat_amm_trasp' => $year_section->slug, 'paged' => 2]);
psr_at_check(wp_list_pluck($main->posts, 'ID') === [$reference_old] && $main->found_posts === 2, 'Main taxonomy query and annual filter agree on the last page');

[$global, $search_years] = psr_at_global_search(['at_search' => 'AT smoke ' . $token, 'at_year' => (string) $old_year]);
psr_at_check(in_array($keep, $global, true) && in_array($old, $global, true) && !in_array($archived, $global, true)
    && in_array($old_year, $search_years, true), 'Global search supports older publication years only for visible exceptions');
[$invalid_global] = psr_at_global_search(['at_search' => 'AT smoke ' . $token, 'at_year' => '202.6']);
psr_at_check($invalid_global === [], 'Malformed global annual filter never returns unfiltered results');
[$filtered, $search_years] = psr_at_global_search(['at_section' => (string) $year_section->term_id, 'at_year' => (string) $old_year]);
psr_at_check(count($filtered) === 2 && in_array($reference_old, $filtered, true) && in_array($reference_second, $filtered, true)
    && $search_years === [$start_year, $old_year], 'Global search scoped to a section uses its reference year');

$ajax = psr_at_async_list($year_section, 'anno=' . $old_year . '&order_type=alfabetico_desc&max_posts=1&paged=2');
psr_at_check($ajax['success'] && strpos($ajax['data']['html'], 'AT smoke alpha reference') !== false
    && strpos($ajax['data']['html'], 'AT smoke beta reference') === false
    && preg_match('/<section class="dci-at-year-group"[^>]*>.*class="dci-at-year-group__year">' . $old_year
        . '<\/span>.*AT smoke alpha reference.*<\/section>/s', $ajax['data']['html']),
    'AJAX renders the same filtered last page with its card inside the annual group');

psr_at_check(dci_at_bulk_move_one($keep, (int) $year_section->term_id) === 'missing_year'
    && has_term($standard->term_id, 'tipi_cat_amm_trasp', $keep), 'Bulk move leaves the original category when the destination requires an explicit year');

$routes = rest_get_server()->get_routes();
psr_at_check(!isset($routes['/wp/v2/elemento_trasparenza']) && !$box->prop('show_in_rest'), 'No REST endpoint exposes or edits the item exception');

wp_set_current_user($admin->ID);
$archive_args = dci_at_section_query_args($standard);
psr_at_check(dci_at_can_access_single_publication(get_post($archived)), 'Authorized archive reader retains direct access');
psr_at_check(dci_at_section_shows_archive($archive_args), 'Administrator retains access to the archive');
$archive_args['dci_at_publications'] = 'archive';
psr_at_check(count(psr_at_results($archive_args)) === 2 && in_array($archived, psr_at_results($archive_args), true)
    && !in_array($keep, psr_at_results($archive_args), true), 'Archive excludes items already visible through an exception');

insertTaxonomyTrasparenzaTerms(['structure']);
$parent = get_term_by('name', 'Disposizioni generali', 'tipi_cat_amm_trasp');
$name = 'Piano integrato di attività e organizzazione (PIAO)';
$piao = dci_find_trasparenza_term_by_name($name, 'tipi_cat_amm_trasp', $parent->term_id);
psr_at_check($piao instanceof WP_Term, 'Default structure includes PIAO as a second-level section');
wp_update_term($piao->term_id, 'tipi_cat_amm_trasp', ['name' => 'PIAO', 'slug' => 'piao', 'parent' => $standard->term_id]);
wp_set_object_terms($old, [$piao->term_id], 'tipi_cat_amm_trasp', true);
insertTaxonomyTrasparenzaTerms(['structure']);
insertTaxonomyTrasparenzaTerms(['structure']);
$registered_piao = dci_find_trasparenza_term_by_name($name, 'tipi_cat_amm_trasp', $parent->term_id);
psr_at_check($registered_piao && $registered_piao->term_id === $piao->term_id
    && has_term($piao->term_id, 'tipi_cat_amm_trasp', $old)
    && !get_term_by('name', 'PIAO', 'tipi_cat_amm_trasp'), 'Two structure reloads reuse the existing PIAO and preserve its publications');

$acts_term = get_term_by('name', 'Atti di concessione', 'tipi_cat_amm_trasp');
$dedicated = psr_at_post('dedicated old', $old_year, [], ['post_type' => 'atto_concessione']);
$main->queried_object = $acts_term;
$dedicated_args = ['post_type' => 'atto_concessione'];
wp_set_current_user(0);
update_term_meta($acts_term->term_id, DCI_AT_SECTION_KEEP, '0');
psr_at_check(!in_array($dedicated, psr_at_results($dedicated_args + dci_at_custom_section_query_args()), true), 'The ordinary cutoff applies to a dedicated content type');
update_term_meta($acts_term->term_id, DCI_AT_SECTION_KEEP, '1');
psr_at_check(in_array($dedicated, psr_at_results($dedicated_args + dci_at_custom_section_query_args($old_year)), true), 'The section setting also applies to a dedicated list and its publication-year filter');
