<?php
global $wpdb;

$max_posts = dci_sanitize_posts_per_page(isset($_GET['max_posts']) ? $_GET['max_posts'] : 10, 10, 50);
$main_search_query = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';
$paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
if ($paged < 2) {
    $paged = max(
        isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1,
        isset($_GET['page']) ? max(1, absint($_GET['page'])) : 1,
        isset($_GET['titolari_page']) ? max(1, absint($_GET['titolari_page'])) : 1
    );
}
$selected_year = isset($_GET['filter_year']) ? intval($_GET['filter_year']) : 0;
$section = get_queried_object();
$organize_by_year = dci_at_section_flag($section, DCI_AT_SECTION_REFERENCE_YEAR);
$show_all_publications = dci_at_section_flag($section, DCI_AT_SECTION_KEEP);
// Storico: pubblicazione anteriore alla soglia e cessazione da oltre tre anni.
$public_start_year = (int) wp_date('Y') - 3;
$can_view_archive = !$show_all_publications && dci_user_can_view_trasparenza_archive();
$archive_paged = isset($_GET['titolari_archive_page']) ? max(1, absint($_GET['titolari_archive_page'])) : 1;
$allowed_order_types = array('data_desc', 'data_asc', 'alfabetico_asc', 'alfabetico_desc');
$order_type = isset($_GET['order_type']) ? sanitize_key($_GET['order_type']) : 'data_desc';
if (!in_array($order_type, $allowed_order_types, true)) {
    $order_type = 'data_desc';
}

// Anni disponibili
$years_visibility = ($can_view_archive || $show_all_publications) ? '' : ' AND NOT ' . dci_titolare_incarico_archive_sql();
$years = $wpdb->get_col("
    SELECT DISTINCT YEAR(post_date) AS publication_year
    FROM {$wpdb->posts}
    WHERE post_type = 'titolare_incarico'
      AND post_status = 'publish'
      AND post_password = ''
      {$years_visibility}
    ORDER BY publication_year DESC
");



$args = array(
    'post_type'       => 'titolare_incarico',
    'post_status'     => 'publish',
    'has_password'    => false,
    'dci_titolari_visibility' => $show_all_publications ? 'all' : 'public',
    'dci_at_publications' => 'all',
    'dci_at_sort_year' => $organize_by_year,
    'posts_per_page'  => $max_posts,
    'orderby'         => array(
        'date' => 'DESC',
        'ID'   => 'DESC',
    ),
    'paged'              => $paged,
    's'               => $main_search_query, // Per la ricerca generica su titolo/contenuto
);

if ($order_type === 'alfabetico_asc' || $order_type === 'alfabetico_desc') {
    $order_direction = $order_type === 'alfabetico_desc' ? 'DESC' : 'ASC';
    $args['orderby'] = array(
        'title' => $order_direction,
        'ID'    => $order_direction,
    );
} else {
    $order_direction = $order_type === 'data_asc' ? 'ASC' : 'DESC';
    $args['orderby'] = array(
        'date' => $order_direction,
        'ID'   => $order_direction,
    );
}

if (!empty($main_search_query)) {
    $args['s'] = $main_search_query;
}

$args['date_query'] = [];

if ($selected_year > 0) {
    $args['date_query'][] = ['year' => $selected_year];
}

$prefix = "_dci_titolare_incarico_";

// Query personalizzata
$the_query = new WP_Query($args);
$archive_query = null;

if ($can_view_archive) {
    $archive_args = $args;
    $archive_args['paged'] = $archive_paged;
    $archive_args['dci_titolari_visibility'] = 'archive';

    $archive_query = new WP_Query($archive_args);
}



// SEARCH BAR
?>
<form method="get" class="incarichi-filtro-form t-primary">
    <div class="incarichi-filtro-form__head">
        <h3 class="incarichi-filtro-form__title text-decoration-none">Filtra i titolari</h3>
        <p class="incarichi-filtro-form__intro text-decoration-none">Usa i campi qui sotto per trovare più velocemente i contenuti pubblicati.</p>
    </div>
    <div class="incarichi-filtro-form__grid">
    <div class="incarichi-filtro-form__field incarichi-filtro-form__field--search">
    <label for="search" class="form-label">Cerca</label>
    <input type="search" id="search" name="search" class="form-control" placeholder="Cerca..." value="<?php echo esc_attr($main_search_query); ?>">
    </div>

    <div class="incarichi-filtro-form__field">
    <label for="filter-year" class="form-label"><?php echo esc_html($organize_by_year ? __('Anno di riferimento', 'design_comuni_italia') : __('Anno', 'design_comuni_italia')); ?></label>
    <select id="filter-year" name="filter_year" class="form-select">
        <option value="0" <?php selected($selected_year, 0); ?>>Tutti gli anni</option>
        <?php foreach ($years as $y) : ?>
            <option value="<?php echo esc_attr($y); ?>" <?php selected($selected_year, $y); ?>>
                <?php echo esc_html($y); ?>
            </option>
        <?php endforeach; ?>
    </select>
    </div>

    <div class="incarichi-filtro-form__field">
    <label for="order-type" class="form-label">Ordina per</label>
    <select id="order-type" name="order_type" class="form-select">
        <option value="data_desc" <?php selected($order_type, 'data_desc'); ?>>Data decrescente</option>
        <option value="data_asc" <?php selected($order_type, 'data_asc'); ?>>Data crescente</option>
        <option value="alfabetico_asc" <?php selected($order_type, 'alfabetico_asc'); ?>>Nome crescente</option>
        <option value="alfabetico_desc" <?php selected($order_type, 'alfabetico_desc'); ?>>Nome decrescente</option>
    </select>
    </div>

    <div class="incarichi-filtro-form__field">
    <label for="max-posts" class="form-label">Elementi per pagina</label>
    <select id="max-posts" name="max_posts" class="form-select">
        <?php foreach ([5, 10, 20, 50, 100] as $num) : ?>
            <option value="<?php echo $num; ?>" <?php selected($max_posts, $num); ?>><?php echo $num; ?></option>
        <?php endforeach; ?>
    </select>
    </div>

    <div class="btn-wrapper incarichi-filtro-form__actions">
        <button type="submit" class="btn btn-primary">Filtra</button>
    </div>
    </div>
</form>

<?php
// Collegamenti in evidenza sotto la ricerca e prima dei record manuali.
get_template_part('template-parts/amministrazione-trasparente/titolare_incarico/link-evidenza');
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

<?php if ($the_query->have_posts()){
    $previous_year = null;
    while ($the_query->have_posts()){
        $the_query->the_post();
        if ($organize_by_year) {
            dci_at_open_year_group(get_post(), $previous_year);
        }
        get_template_part('template-parts/amministrazione-trasparente/titolare_incarico/card');
    }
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
                    'page_arg' => 'titolari_page',
                ]
            );
            ?>
        </nav>
    </div>
<?php } else {
    get_template_part('template-parts/amministrazione-trasparente/titolare_incarico/nessun-risultato', null, [
        'start_year' => $public_start_year,
        'has_filters' => trim($main_search_query) !== '' || $selected_year > 0,
        'paged' => $paged,
        'can_view_archive' => $can_view_archive,
    ]);
} ?>

<?php if ($archive_query instanceof WP_Query && $archive_query->have_posts()) { ?>
    <?php
    get_template_part(
        'template-parts/amministrazione-trasparente/archivio-amministratori',
        null,
        [
            'start_year' => $public_start_year,
            'count' => $archive_query->found_posts,
            'section' => 'titolare_incarico',
        ]
    );
    ?>

    <?php $previous_year = null;
    while ($archive_query->have_posts()) {
        $archive_query->the_post();
        if ($organize_by_year) {
            dci_at_open_year_group(get_post(), $previous_year);
        }
        get_template_part('template-parts/amministrazione-trasparente/titolare_incarico/card');
    }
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
                    'page_arg' => 'titolari_archive_page',
                ]
            );
            ?>
        </nav>
    </div>
<?php } ?>
<!-- STILE -->
<style>
form.incarichi-filtro-form {
    padding: 1.1rem;
    background: #fff;
    border: 1px solid #dfe7f0;
    border-radius: 8px;
    box-shadow: 0 10px 24px rgba(23,50,77,.07);
    max-width: 100%;
    margin-bottom: 2rem;
}
.incarichi-filtro-form__head { margin-bottom: 1rem; }
.incarichi-filtro-form__title { margin-bottom: .35rem; font-size: 1.2rem; }
.incarichi-filtro-form__intro { margin-bottom: 0; }
.incarichi-filtro-form__grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 1rem; align-items: end; }
.incarichi-filtro-form__field,
.incarichi-filtro-form__actions { min-width: 0; }
.incarichi-filtro-form__actions { display: flex; }
form.incarichi-filtro-form label {
    font-weight: 600;
    color: currentColor;
    margin-bottom: .45rem;
}
form.incarichi-filtro-form input[type="search"],
form.incarichi-filtro-form select {
    border: 1px solid #c7d4e2;
    min-height: 48px;
    max-width: none;
    width: 100%;
    border-radius: 6px;
}
form.incarichi-filtro-form input[type="search"]:focus,
form.incarichi-filtro-form select:focus {
    border-color: currentColor;
    box-shadow: 0 0 0 .2rem rgba(6, 62, 138, .12);
    outline: none;
}
form.incarichi-filtro-form button.btn-primary {
    padding: 0.65rem 1.5rem;
    font-weight: 600;
    border-radius: 6px;
    min-height: 48px;
    width: 100%;
    cursor: pointer;
    transition: background-color 0.3s ease, box-shadow 0.3s ease;
}

/* PAGINAZIONE */
.pagination-wrapper .pagination {
    display: flex;
    justify-content: center;
    list-style: none;
    padding-left: 0;
    margin-top: 1.5rem;
    gap: 0.5rem;
}
.pagination-wrapper .page-link {
    display: block;
    padding: 0.5rem 0.9rem;
    color: var(--bs-primary, rgb(6, 62, 138));
    border: 1.5px solid var(--bs-primary, rgb(6, 62, 138));
    border-radius: 0.4rem;
    font-weight: 600;
    text-decoration: none;
    transition: background-color 0.25s ease, color 0.25s ease, box-shadow 0.25s ease;
    min-width: 40px;
    text-align: center;
}
.pagination-wrapper .page-link:hover {
    background-color: var(--bs-primary, rgb(6, 62, 138));
    color: white;
    box-shadow: 0 0 8px rgba(13, 110, 253, 0.5);
}
.pagination-wrapper .page-item.active .page-link {
    background-color: var(--bs-primary, rgb(6, 62, 138));
    border-color: var(--bs-primary, rgb(6, 62, 138));
    color: white;
    cursor: default;
    box-shadow: 0 0 12px rgba(13, 110, 253, 0.75);
}
@media (max-width: 991.98px) {
    .incarichi-filtro-form__grid { grid-template-columns: 1fr 1fr; }
    .incarichi-filtro-form__field--search,
    .incarichi-filtro-form__actions { grid-column: 1 / -1; }
}
@media (max-width: 575.98px) {
    .incarichi-filtro-form__grid { grid-template-columns: 1fr; }
}
</style>
