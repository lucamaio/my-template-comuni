<?php
/**
 * Prepara la ricerca globale dell'Amministrazione Trasparente.
 *
 * Il file viene incluso da categorie.php e rende disponibili nello stesso
 * scope i dati usati dal modulo e dall'elenco dei risultati.
 */

$at_public_start_year = dci_at_public_start_year();
$at_can_view_archive = function_exists('dci_user_can_view_trasparenza_archive')
    && dci_user_can_view_trasparenza_archive();

$at_search_term = isset($_GET['at_search']) && is_string($_GET['at_search'])
    ? sanitize_text_field(wp_unslash($_GET['at_search']))
    : '';
$at_search_page = isset($_GET['at_page']) && is_scalar($_GET['at_page'])
    ? max(1, absint($_GET['at_page']))
    : 1;
$at_search_order = isset($_GET['at_order']) && is_scalar($_GET['at_order'])
    ? sanitize_key(wp_unslash($_GET['at_order']))
    : 'data_desc';
$at_search_section = isset($_GET['at_section']) && is_scalar($_GET['at_section'])
    ? absint($_GET['at_section'])
    : 0;
$at_raw_search_year = $_GET['at_year'] ?? '';
$at_requested_search_year = dci_at_parse_year($at_raw_search_year);
$at_search_year = $at_requested_search_year;
$at_search_year_outside_public_range = false;
$at_search_year_invalid = dci_at_year_filter_requested($at_raw_search_year) && !$at_requested_search_year;
$at_search_orders = [
    'data_desc'       => ['orderby' => 'date', 'order' => 'DESC'],
    'data_asc'        => ['orderby' => 'date', 'order' => 'ASC'],
    'alfabetico_asc'  => ['orderby' => 'title', 'order' => 'ASC'],
    'alfabetico_desc' => ['orderby' => 'title', 'order' => 'DESC'],
];

if (!isset($at_search_orders[$at_search_order])) {
    $at_search_order = 'data_desc';
}

$at_search_query = null;
$at_category_results = [];
$at_search_term_length = function_exists('mb_strlen')
    ? mb_strlen($at_search_term, 'UTF-8')
    : strlen($at_search_term);
$at_search_too_short = $at_search_term !== ''
    && $at_search_term_length < 2;
$at_search_has_text = !$at_search_too_short && $at_search_term !== '';
$at_search_has_filters = false;
$at_search_post_types = ['elemento_trasparenza'];
$at_search_section_terms = [];
$at_custom_section_terms = [];
$at_search_section_options = [];


$at_custom_search_types = [
    'bando' => [
        'option' => 'ck_bandidigaratemplatepersonalizzato',
        'section' => 'Atti, documenti e link a BDNCP',
    ],
    'atto_concessione' => [
        'option' => 'ck_attidiconcessione',
        'section' => 'Atti di concessione',
    ],
    'titolare_incarico' => [
        'option' => 'ck_titolariIncarichiCollaborazioneConsulenzaTemplatePersonalizzato',
        'section' => 'Titolari di incarichi di collaborazione o consulenza',
    ],
    'incarichi_dip' => [
        'option' => 'ck_incarichieautorizzazioniaidipendenti',
        'section' => 'Incarichi conferiti e autorizzati ai dipendenti',
    ],
    'incarico_dirig' => [
        'option' => 'ck_incarichidirigenzialitemplatepersonalizzato',
        'enabled_when' => 'not_false_empty',
        'sections' => function_exists('dci_incarico_dirigenziale_sections')
            ? dci_incarico_dirigenziale_sections()
            : [
                'vertice' => 'Titolari di incarichi dirigenziali amministrativi di vertice',
                'dirigenti' => 'Incarichi dirigenziali a qualsiasi titolo conferiti',
                'cessati' => 'Dirigenti cessati',
            ],
        'section_meta' => '_dci_incarico_dirigenziale_sezione_pubblicazione',
    ],
];

foreach ($at_custom_search_types as $at_post_type => $at_search_config) {
    $at_search_option_value = dci_get_option($at_search_config['option'], 'Trasparenza');
    $at_search_is_enabled = ($at_search_config['enabled_when'] ?? '') === 'not_false_empty'
        ? ($at_search_option_value !== 'false' && $at_search_option_value !== '')
        : ($at_search_option_value === 'true');

    if (
        !$at_search_is_enabled
        || !post_type_exists($at_post_type)
    ) {
        continue;
    }

    $at_section_names = $at_search_config['sections'] ?? [$at_search_config['section']];
    $at_public_section_terms = [];

    foreach ($at_section_names as $at_section_key => $at_section_name) {
        $at_section_term = dci_at_get_mapped_section($at_section_name);

        if (
            !($at_section_term instanceof WP_Term)
            || !dci_at_searchable_section($at_section_term)
        ) {
            continue;
        }

        $at_public_section_terms[(string) $at_section_key] = $at_section_term;
    }

    if (empty($at_public_section_terms)) {
        continue;
    }

    $at_search_post_types[] = $at_post_type;
    $at_search_section_terms[$at_post_type] = reset($at_public_section_terms);
    $at_custom_section_terms[$at_post_type] = [
        'terms' => $at_public_section_terms,
        'section_meta' => $at_search_config['section_meta'] ?? '',
    ];
}

$at_search_post_types = array_values(array_unique($at_search_post_types));

$at_public_section_terms = get_terms([
    'taxonomy'   => 'tipi_cat_amm_trasp',
    'hide_empty' => false,
    'orderby'    => 'name',
    'order'      => 'ASC',
]);

if (!is_wp_error($at_public_section_terms)) {
    foreach ($at_public_section_terms as $at_public_section_term) {
        if (!dci_at_searchable_section($at_public_section_term)) {
            continue;
        }

        $at_search_section_options[(int) $at_public_section_term->term_id] = $at_public_section_term;
    }
}

if ($at_search_section > 0 && empty($at_search_section_options[$at_search_section])) {
    $at_search_section = 0;
}

$at_selected_section = $at_search_section_options[$at_search_section] ?? null;
$at_reference_year = dci_at_section_flag($at_selected_section, DCI_AT_SECTION_REFERENCE_YEAR);
$at_exception_term_ids = [];
foreach ($at_selected_section ? [$at_selected_section] : $at_search_section_options as $at_section_term) {
    if (dci_at_section_flag($at_section_term, DCI_AT_SECTION_KEEP)
        && trim((string) get_term_meta($at_section_term->term_id, 'term_url', true)) === '') {
        $at_exception_term_ids[] = (int) $at_section_term->term_id;
    }
}

$at_custom_matches = [];
$at_custom_exceptions = [];
foreach ($at_custom_section_terms as $at_post_type => $at_config) {
    foreach ($at_config['terms'] as $at_section_key => $at_section_term) {
        if ($at_search_section && (int) $at_section_term->term_id !== $at_search_section) {
            continue;
        }
        $at_custom_matches[$at_post_type] ??= [];
        if ($at_config['section_meta'] !== '') {
            $at_custom_matches[$at_post_type][] = $at_section_key;
        }
        if (in_array((int) $at_section_term->term_id, $at_exception_term_ids, true)) {
            $at_custom_exceptions[$at_post_type] ??= [];
            if ($at_config['section_meta'] !== '') {
                $at_custom_exceptions[$at_post_type][] = $at_section_key;
            }
        }
    }
}

$at_query_args = [
    'dci_at_global_search'             => true,
    'dci_at_publications'              => $at_can_view_archive ? 'all' : 'public',
    'dci_at_search_exception_terms'    => $at_exception_term_ids,
    'dci_at_search_custom_exceptions'  => $at_custom_exceptions,
    'dci_at_search_section'            => $at_search_section,
    'dci_at_search_custom_sections'    => $at_custom_matches,
    'dci_at_reference_year'            => $at_reference_year,
    'post_type'                        => $at_search_post_types,
    'post_status'                      => 'publish',
    'has_password'                     => false,
    'ignore_sticky_posts'              => true,
] + dci_at_section_order($at_search_order);

$at_search_years = dci_at_query_years($at_query_args);
if (!$at_reference_year) {
    $at_search_years = array_values(array_unique(array_merge(
        range((int) wp_date('Y'), $at_public_start_year),
        $at_search_years
    )));
    rsort($at_search_years, SORT_NUMERIC);
}

if ($at_search_year > 0 && !in_array($at_search_year, $at_search_years, true)) {
    $at_search_year_outside_public_range = !$at_reference_year && !$at_can_view_archive
        && $at_search_year < $at_public_start_year;
    $at_search_year_invalid = !$at_search_year_outside_public_range;
    $at_search_year = 0;
}
$at_search_has_filters = $at_search_section > 0 || $at_search_year > 0;

if ((!$at_search_has_text && !$at_search_has_filters)
    || $at_search_year_invalid || $at_search_year_outside_public_range) {
    return;
}

if ($at_search_has_text) {
    $at_category_query = get_terms([
        'taxonomy'   => 'tipi_cat_amm_trasp',
        'hide_empty' => false,
        'search'     => $at_search_term,
        'orderby'    => 'name',
        'order'      => 'ASC',
        'number'     => 50,
    ]);

    if (!is_wp_error($at_category_query)) {
        $at_category_results = array_values(array_filter($at_category_query, 'dci_at_searchable_section'));

        if ($at_search_section > 0) {
            $at_category_results = array_values(array_filter(
                $at_category_results,
                static function ($term) use ($at_search_section) {
                    return (int) $term->term_id === $at_search_section
                        || (int) $term->parent === $at_search_section;
                }
            ));
        }
    }
}

$at_query_args['posts_per_page'] = 10;
$at_query_args['paged'] = $at_search_page;
$at_query_args['dci_at_year'] = $at_search_year;
$at_query_args['dci_at_sort_year'] = $at_reference_year;
if ($at_search_has_text) {
    $at_query_args['s'] = $at_search_term;
}

$at_search_query = new WP_Query($at_query_args);

if ($at_search_query->have_posts()) {
    foreach ($at_search_query->posts as $at_search_post) {
        if (
            !($at_search_post instanceof WP_Post)
            || empty($at_custom_section_terms[$at_search_post->post_type]['section_meta'])
        ) {
            continue;
        }

        $at_section_key = (string) get_post_meta(
            $at_search_post->ID,
            $at_custom_section_terms[$at_search_post->post_type]['section_meta'],
            true
        );

        if (
            $at_section_key !== ''
            && !empty($at_custom_section_terms[$at_search_post->post_type]['terms'][$at_section_key])
        ) {
            $at_search_section_terms[$at_search_post->ID] = $at_custom_section_terms[$at_search_post->post_type]['terms'][$at_section_key];
        }
    }
}
