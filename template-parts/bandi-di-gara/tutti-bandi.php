<?php

$max_posts = dci_sanitize_posts_per_page(isset($_GET['max_posts']) ? $_GET['max_posts'] : 10, 10, 50);
$main_search_query = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';

$paged = max(
    1,
    (int) get_query_var('paged'),
    (int) get_query_var('page'),
    isset($_GET['paged']) ? absint($_GET['paged']) : 0,
    isset($_GET['bandi_page']) ? absint($_GET['bandi_page']) : 0
);

// Recupera i valori attuali dei filtri dalla URL per mantenere lo stato della ricerca
$current_oggetto               = isset($_GET['oggetto']) ? sanitize_text_field($_GET['oggetto']) : '';
$current_cig                   = isset($_GET['cig']) ? sanitize_text_field($_GET['cig']) : '';
$current_procedura_contraente  = isset($_GET['procedura_contraente']) ? sanitize_text_field($_GET['procedura_contraente']) : '';
$current_stato                 = isset($_GET['stato']) ? sanitize_text_field($_GET['stato']) : '';
$current_anno                  = dci_at_parse_year($_GET['anno'] ?? '');
$public_start_year             = dci_at_public_start_year();
$section_args                  = dci_at_custom_section_query_args();
$organize_by_year              = $section_args['dci_at_sort_year'];
$can_view_archive              = !$section_args['dci_at_section_keeps_all'] && dci_user_can_view_trasparenza_archive();
$archive_paged                 = isset($_GET['bandi_archive_page']) ? max(1, absint($_GET['bandi_archive_page'])) : 1;
$allowed_order_types           = array('data_desc', 'data_asc', 'alfabetico_asc', 'alfabetico_desc');
$order_type                    = isset($_GET['order_type']) ? sanitize_key($_GET['order_type']) : 'data_desc';
if (!in_array($order_type, $allowed_order_types, true)) {
    $order_type = 'data_desc';
}

$form_action = '';
$current_object = get_queried_object();
if ($current_object instanceof WP_Term) {
    $term_link = get_term_link($current_object);
    $form_action = !is_wp_error($term_link) ? $term_link : '';
} elseif (get_queried_object_id()) {
    $form_action = get_permalink(get_queried_object_id());
}


// Funzione per ottenere gli anni disponibili (es. ultimi 10 anni, o da un CPT specifico)
if ( ! function_exists( 'dci_get_available_years' ) ) {
    function dci_get_available_years() {
        $years = array();
        $current_year = gmdate('Y');
        for ($i = $current_year; $i >= $current_year - 12; $i--) { // Ultimi 10 anni
            $years[] = (string) $i;
        }
        return $years;
    }
}

// Funzione per ottenere gli stati disponibili (es. Pubblicato, Scaduto, Chiuso, ecc.)
if ( ! function_exists( 'dci_get_available_states' ) ) {
    function dci_get_available_states() {
        return [
            'attivo'    => 'Attivo',
            'scaduto'   => 'Scaduto',
            // 'archiviato' => 'Archiviato', // Questo stato richiede un meta field specifico o una logica più complessa se basato su date
        ];
    }
}


// --- FINE DEFINIZIONI FUNZIONI NECESSARIE ---


$args = array(
    'post_type'       => 'bando',
    'post_status'     => 'publish',
    'posts_per_page'  => $max_posts,
    'meta_key'        => '_dci_bando_data_inizio',
    'orderby'         => array(
        'meta_value_num' => 'DESC',
        'ID'             => 'DESC',
    ),
    'paged'              => $paged,
    's'               => $main_search_query, // Per la ricerca generica su titolo/contenuto
) + $section_args;

if ($order_type === 'alfabetico_asc' || $order_type === 'alfabetico_desc') {
    $order_direction = $order_type === 'alfabetico_desc' ? 'DESC' : 'ASC';
    $args['orderby'] = array(
        'title' => $order_direction,
        'ID'    => $order_direction,
    );
} else {
    $order_direction = $order_type === 'data_asc' ? 'ASC' : 'DESC';
    $args['orderby'] = array(
        'meta_value_num' => $order_direction,
        'ID'             => $order_direction,
    );
}

$meta_query_array = array(); // Inizializza l'array per le meta query
$meta_query_array['relation'] = 'AND'; // Combina tutti i filtri con AND

// Filtro per Oggetto
if ( ! empty( $current_oggetto ) ) {
    $meta_query_array[] = array(
        'key'     => '_dci_bando_oggetto',
        'value'   => $current_oggetto,
        'compare' => 'LIKE',
    );
}

// Filtro per CIG
if ( ! empty( $current_cig ) ) {
    $meta_query_array[] = array(
        'key'     => '_dci_bando_cig',
        'value'   => $current_cig,
        'compare' => 'LIKE',
    );
}

// Filtro per Procedura scelta Contraente
if ( ! empty( $current_procedura_contraente ) ) {
    $meta_query_array[] = array(
        'key'     => '_dci_bando_scleta_contraente',
        'value'   => $current_procedura_contraente,
        'compare' => '=',
    );
}

// Filtro per Anno
if ($organize_by_year) {
    $args['dci_at_year'] = $current_anno;
} elseif ($current_anno) {
    $start_of_year = strtotime("{$current_anno}-01-01 00:00:00");
    $end_of_year = strtotime("{$current_anno}-12-31 23:59:59");

    $meta_query_array[] = array(
        'key'     => '_dci_bando_data_inizio',
        'value'   => array( $start_of_year, $end_of_year ),
        'type'    => 'NUMERIC',
        'compare' => 'BETWEEN',
    );
}

// Filtro per Stato (Logica dinamica basata su date)
if ( ! empty( $current_stato ) ) {
    $today = current_time('timestamp');

    if ( $current_stato === 'attivo' ) {
        $meta_query_array[] = array(
            'relation' => 'AND',
            array(
                'key'     => '_dci_bando_data_inizio',
                'value'   => $today,
                'type'    => 'NUMERIC',
                'compare' => '<=',
            ),
            array(
                'key'     => '_dci_bando_data_fine',
                'value'   => $today,
                'type'    => 'NUMERIC',
                'compare' => '>=',
            ),
        );
    } elseif ( $current_stato === 'scaduto' ) {
        $meta_query_array[] = array(
            'key'     => '_dci_bando_data_fine',
            'value'   => $today,
            'type'    => 'NUMERIC',
            'compare' => '<',
        );
    }
}

// Applica la meta_query solo se ci sono filtri attivi (più di solo 'relation' => 'AND')
if ( count( $meta_query_array ) > 1 ) {
    $args['meta_query'] = $meta_query_array;
}

$the_query = new WP_Query($args);
$archive_query = null;

if ($can_view_archive) {
    $archive_args = $args;
    $archive_args['paged'] = $archive_paged;
    $archive_args['dci_at_publications'] = 'archive';
    $archive_query = new WP_Query($archive_args);
}
$prefix = "_dci_bando_";
?>

<style>
    .dci-filter-panel {
        background: #ffffff;
        border: 1px solid #dfe7f0;
        border-radius: 8px;
        box-shadow: 0 10px 24px rgba(23, 50, 77, 0.07);
        padding: 1.1rem;
        margin-bottom: 1.5rem;
    }

    .dci-filter-panel__title {
        margin-bottom: .35rem;
        font-size: 1.2rem;
        color: currentColor;
    }

    .dci-filter-panel__intro {
        margin-bottom: 1rem;
    }

    .dci-filter-panel .form-control,
    .dci-filter-panel .form-select {
        min-height: 48px;
        border: 1px solid #c7d4e2;
        border-radius: 6px;
        box-shadow: none;
    }

    .dci-filter-panel .form-control:focus,
    .dci-filter-panel .form-select:focus {
        border-color: currentColor;
        box-shadow: 0 0 0 .2rem rgba(6, 62, 138, .12);
    }

    .dci-filter-panel .btn-primary {
        min-height: 48px;
        padding: 0.65rem 1.1rem;
        border-radius: 6px;
        font-weight: 700;
    }

    .dci-filter-panel .btn-primary .icon {
        fill: currentColor;
        margin-right: .35rem;
    }
</style>

<div class="search-bar-container dci-filter-panel t-primary">
    <form role="search" method="get" class="search-form" action="<?php echo esc_url($form_action); ?>">
        <h3 class="dci-filter-panel__title text-decoration-none">Filtra i bandi</h3>
        <p class="dci-filter-panel__intro text-decoration-none">Restringi l'elenco per oggetto, CIG, procedura, stato o anno.</p>
        <div class="row g-3">
            <div class="col-md-6 col-lg-4">
                <label for="oggetto" class="form-label visually-hidden"><?php _e('Oggetto', 'design_comuni_italia'); ?></label>
                <input type="text" class="form-control" id="oggetto" name="oggetto" placeholder="<?php esc_attr_e('Oggetto', 'design_comuni_italia'); ?>" value="<?php echo esc_attr($current_oggetto); ?>">
            </div>
            <div class="col-md-6 col-lg-4">
                <label for="cig" class="form-label visually-hidden"><?php _e('CIG', 'design_comuni_italia'); ?></label>
                <input type="text" class="form-control" id="cig" name="cig" placeholder="<?php esc_attr_e('CIG', 'design_comuni_italia'); ?>" value="<?php echo esc_attr($current_cig); ?>">
            </div>
            <div class="col-md-6 col-lg-4">
                <label for="procedura_contraente" class="form-label visually-hidden"><?php _e('Procedura scelta Contraente', 'design_comuni_italia'); ?></label>
                <select class="form-select" id="procedura_contraente" name="procedura_contraente">
                    <option value=""><?php _e('Procedura scelta Contraente', 'design_comuni_italia'); ?></option>
                    <?php
                    // Ora la funzione è definita qui sopra e può essere chiamata
                    $procedure = dci_tipi_procedura_contraente_array();
                    foreach ($procedure as $proc) {
                        echo '<option value="' . esc_attr($proc) . '"' . selected($current_procedura_contraente, $proc, false) . '>' . esc_html($proc) . '</option>';
                    }
                    ?>
                </select>
            </div>
            <div class="col-md-6 col-lg-4">
                <label for="stato" class="form-label visually-hidden"><?php _e('Stato', 'design_comuni_italia'); ?></label>
                <select class="form-select" id="stato" name="stato">
                    <option value=""><?php _e('Stato', 'design_comuni_italia'); ?></option>
                    <?php
                    $states = dci_get_available_states();
                    foreach ($states as $key => $label) {
                        echo '<option value="' . esc_attr($key) . '"' . selected($current_stato, $key, false) . '>' . esc_html($label) . '</option>';
                    }
                    ?>
                </select>
            </div>
            <div class="col-md-6 col-lg-4">
                <label for="order_type" class="form-label visually-hidden"><?php _e('Ordina per', 'design_comuni_italia'); ?></label>
                <select class="form-select" id="order_type" name="order_type">
                    <option value="data_desc" <?php selected($order_type, 'data_desc'); ?>><?php _e('Data decrescente', 'design_comuni_italia'); ?></option>
                    <option value="data_asc" <?php selected($order_type, 'data_asc'); ?>><?php _e('Data crescente', 'design_comuni_italia'); ?></option>
                    <option value="alfabetico_asc" <?php selected($order_type, 'alfabetico_asc'); ?>><?php _e('Nome crescente', 'design_comuni_italia'); ?></option>
                    <option value="alfabetico_desc" <?php selected($order_type, 'alfabetico_desc'); ?>><?php _e('Nome decrescente', 'design_comuni_italia'); ?></option>
                </select>
            </div>
            <div class="col-md-6 col-lg-4">
                <?php $year_label = $organize_by_year ? __('Anno di riferimento', 'design_comuni_italia') : __('Anno', 'design_comuni_italia'); ?>
                <label for="anno" class="form-label visually-hidden"><?php echo esc_html($year_label); ?></label>
                <select class="form-select" id="anno" name="anno">
                    <option value=""><?php echo esc_html($year_label); ?></option>
                    <?php
                    if ($organize_by_year) {
                        $years_args = ['post_type' => 'bando', 'meta_key' => '_dci_bando_data_inizio'] + $section_args;
                        $years_args['dci_at_publications'] = $can_view_archive ? 'all' : 'public';
                        $years = dci_at_query_years($years_args);
                    } else {
                        $years = dci_get_available_years();
                    }
                    if (!$organize_by_year && $section_args['dci_at_section_keeps_all']) {
                        global $wpdb;
                        $opening_years = $wpdb->get_col("SELECT DISTINCT YEAR(DATE_ADD('1970-01-01', INTERVAL CAST(m.meta_value AS SIGNED) SECOND))
                            FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
                            WHERE p.post_type = 'bando' AND p.post_status = 'publish' AND p.post_password = ''
                            AND m.meta_key = '_dci_bando_data_inizio' AND m.meta_value REGEXP '^[1-9][0-9]*$'");
                        $years = array_values(array_unique(array_merge($years, array_filter($opening_years))));
                        rsort($years, SORT_NUMERIC);
                    } elseif (!$organize_by_year && !$can_view_archive) {
                        $years = array_values(array_filter($years, static function ($year) use ($public_start_year) {
                            return (int) $year >= $public_start_year;
                        }));
                    }
                    foreach ($years as $year) {
                        echo '<option value="' . esc_attr($year) . '"' . selected($current_anno, $year, false) . '>' . esc_html($year) . '</option>';
                    }
                    ?>
                </select>
            </div>
            <div class="col-12 col-md-4 col-lg-3">
                <button type="submit" class="btn btn-primary w-100">
                    <svg class="icon" aria-hidden="true"><use href="#it-search"></use></svg><?php _e('Cerca', 'design_comuni_italia'); ?>
                </button>
            </div>
        </div>
    </form>
</div>

<?php
// Collegamenti in evidenza sotto la ricerca e prima dei contenuti manuali.
get_template_part('template-parts/bandi-di-gara/link-evidenza');
?>

<?php
if (function_exists('dci_render_trasparenza_not_applicable_notice')) {
    dci_render_trasparenza_not_applicable_notice();
}
?>

<p class="dci-results-count mb-4 text-decoration-none" role="status">
    <strong>
        <?php
        printf(
            esc_html__('Totale elementi: %s', 'design_comuni_italia'),
            esc_html(number_format_i18n((int) $the_query->found_posts))
        );
        ?>
    </strong>
</p>

    <?php if ($the_query->have_posts()) : ?>
        <?php $previous_year = null;
        while ($the_query->have_posts()) : $the_query->the_post();
            if ($organize_by_year) {
                dci_at_open_year_group(get_post(), $previous_year);
            }
            get_template_part('template-parts/bandi-di-gara/card');
        endwhile;
        dci_at_close_year_group($previous_year);
        wp_reset_postdata();?>
        <div class="row my-4">
    <nav class="pagination-wrapper justify-content-center col-12" aria-label="Navigazione pagine">
        <?php
        get_template_part(
            'template-parts/amministrazione-trasparente/paginazione-personalizzata',
            null,
            [
                'query'    => $the_query,
                'current'  => $paged,
                'page_arg' => 'bandi_page',
            ]
        );
        ?>
    </nav>
</div>
    <?php else : ?>
        <?php get_template_part('template-parts/bandi-di-gara/nessun-risultato', null, [
            'start_year' => $public_start_year,
            'has_filters' => $main_search_query !== '' || $current_oggetto !== '' || $current_cig !== '' || $current_procedura_contraente !== '' || $current_stato !== '' || !empty($current_anno),
            'paged' => $paged,
            'can_view_archive' => $can_view_archive,
        ]); ?>
    <?php endif; ?>

    <?php if ($archive_query instanceof WP_Query && $archive_query->have_posts()) : ?>
        <?php
        get_template_part(
            'template-parts/bandi-di-gara/avviso-storico',
            null,
            [
                'start_year' => $public_start_year,
                'count' => $archive_query->found_posts,
            ]
        );
        ?>

        <?php $previous_year = null;
        while ($archive_query->have_posts()) : $archive_query->the_post();
            if ($organize_by_year) {
                dci_at_open_year_group(get_post(), $previous_year);
            }
            get_template_part('template-parts/bandi-di-gara/card');
        endwhile;
        dci_at_close_year_group($previous_year);
        wp_reset_postdata(); ?>

        <div class="row my-4">
            <nav class="pagination-wrapper justify-content-center col-12" aria-label="Navigazione contenuti storici">
                <?php
                get_template_part(
                    'template-parts/amministrazione-trasparente/paginazione-personalizzata',
                    null,
                    [
                        'query' => $archive_query,
                        'current' => $archive_paged,
                        'page_arg' => 'bandi_archive_page',
                    ]
                );
                ?>
            </nav>
        </div>
    <?php endif; ?>
