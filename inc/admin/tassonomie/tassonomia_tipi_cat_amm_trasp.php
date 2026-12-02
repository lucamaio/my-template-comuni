<?php
require_once dirname(__DIR__, 2) . '/trasparenza-extra-sections.php';
/* -------------------------------------------------------------
 *  TASSONOMIA: tipi_cat_amm_trasp
 * ----------------------------------------------------------- */

/**
 * 1. Registrazione tassonomia
 */
add_action( 'init', 'dci_register_taxonomy_tipi_cat_amm_trasp', -10 );
function dci_register_taxonomy_tipi_cat_amm_trasp() {
	$labels = array(
		'name'              => _x( 'Categorie Trasparenza', 'taxonomy general name', 'design_comuni_italia' ),
		'singular_name'     => _x( 'Categoria Trasparenza', 'taxonomy singular name', 'design_comuni_italia' ),
		'search_items'      => __( 'Cerca categorie', 'design_comuni_italia' ),
		'add_new_item'      => __( 'Aggiungi categoria', 'design_comuni_italia' ),
		'edit_item'         => __( 'Modifica categoria', 'design_comuni_italia' ),
		'parent_item'       => __( 'Categoria superiore', 'design_comuni_italia' ),
		'back_to_items'     => __( 'Torna alle Categorie Trasparenza', 'design_comuni_italia' ),
	);

	$args = array(
		'hierarchical'      => true,
		'labels'            => $labels,
		'public'            => true,
		'show_ui'           => true,
		'show_admin_column' => true,
		'query_var'         => true,
		'rewrite'           => array( 'slug' => 'tipi_cat_amm_trasp' ),
		'capabilities'      => array(
			'manage_terms' => 'manage_tipi_cat_amm_trasp',
			'edit_terms'   => 'edit_tipi_cat_amm_trasp',
			'delete_terms' => 'delete_tipi_cat_amm_trasp',
			'assign_terms' => 'assign_tipi_cat_amm_trasp',
		),
	);

	register_taxonomy( 'tipi_cat_amm_trasp', array( 'elemento_trasparenza' ), $args );
}

add_filter( 'term_updated_messages', 'dci_at_term_admin_messages' );
function dci_at_term_admin_messages( $messages ) {
	$messages['tipi_cat_amm_trasp'] = [
		1 => __( 'Categoria aggiunta.', 'design_comuni_italia' ),
		2 => __( 'Categoria eliminata.', 'design_comuni_italia' ),
		3 => __( 'Categoria aggiornata.', 'design_comuni_italia' ),
		4 => __( 'Impossibile aggiungere la categoria.', 'design_comuni_italia' ),
		5 => __( 'Impossibile aggiornare la categoria.', 'design_comuni_italia' ),
		6 => __( 'Categorie selezionate eliminate.', 'design_comuni_italia' ),
	];
	return $messages;
}



/**
 * Campi personalizzati aggiunta/modifica termine
 */
add_action( 'tipi_cat_amm_trasp_add_form_fields', 'dci_tassonomia_add_fields' );
add_action( 'tipi_cat_amm_trasp_edit_form_fields', 'dci_tassonomia_edit_fields' );

if ( ! function_exists( 'dci_get_trasparenza_not_applicable_default_message' ) ) {
	function dci_get_trasparenza_not_applicable_default_message() {
		return __( 'L’obbligo di pubblicazione non è applicabile all’amministrazione.', 'design_comuni_italia' );
	}
}

if ( ! function_exists( 'dci_get_trasparenza_not_applicable_message' ) ) {
	function dci_get_trasparenza_not_applicable_message( $term_id ) {
		$custom_message = trim(
			(string) get_term_meta( (int) $term_id, 'messaggio_obbligo_non_applicabile', true )
		);

		return '' !== $custom_message
			? $custom_message
			: dci_get_trasparenza_not_applicable_default_message();
	}
}

add_action( 'admin_enqueue_scripts', 'dci_at_enqueue_term_admin_assets' );
function dci_at_enqueue_term_admin_assets() {
	$screen = get_current_screen();
	if ( ! $screen || 'tipi_cat_amm_trasp' !== $screen->taxonomy || ! in_array( $screen->base, [ 'edit-tags', 'term' ], true ) ) {
		return;
	}

	$directory = get_template_directory();
	$url = get_template_directory_uri();
	$style = '/inc/admin-css/trasparenza-categorie.css';
	$script = '/inc/admin-js/trasparenza-categorie.js';

	wp_enqueue_style( 'dci-at-term-admin', $url . $style, [ 'dashicons' ], filemtime( $directory . $style ) );
	wp_enqueue_script( 'dci-at-term-admin', $url . $script, [ 'jquery' ], filemtime( $directory . $script ), true );
	wp_localize_script( 'dci-at-term-admin', 'dciAtTermAdmin', [
		'taxonomy'      => $screen->taxonomy,
		'notifications' => __( 'Notifiche Categorie Trasparenza', 'design_comuni_italia' ),
		'dismiss'       => __( 'Chiudi notifica', 'design_comuni_italia' ),
		'success'       => __( 'Operazione completata', 'design_comuni_italia' ),
		'info'          => __( 'Informazione', 'design_comuni_italia' ),
		'warning'       => __( 'Attenzione', 'design_comuni_italia' ),
		'error'         => __( 'Errore', 'design_comuni_italia' ),
		'added'         => __( 'Categoria aggiunta.', 'design_comuni_italia' ),
		'deleted'       => __( 'Categoria eliminata.', 'design_comuni_italia' ),
		'updated'       => __( 'Categoria aggiornata.', 'design_comuni_italia' ),
		'failed'        => __( 'Non è stato possibile completare l’operazione. Riprova.', 'design_comuni_italia' ),
	] );
}

function dci_tassonomia_add_fields() {
	dci_at_render_term_settings();
}

function dci_tassonomia_edit_fields( $term ) {
	?>
	<tr class="dci-at-term-settings-row">
		<td colspan="2"><?php dci_at_render_term_settings( $term ); ?></td>
	</tr>
	<?php
}

add_action( 'tipi_cat_amm_trasp_term_edit_form_top', 'dci_at_render_term_edit_header' );
function dci_at_render_term_edit_header() {
	$url = add_query_arg(
		[ 'taxonomy' => 'tipi_cat_amm_trasp', 'post_type' => 'elemento_trasparenza' ],
		admin_url( 'edit-tags.php' )
	);
	?>
	<div class="dci-at-term-edit-header">
		<a class="button dci-at-term-back-button" href="<?php echo esc_url( $url ); ?>">
			<span class="dci-at-term-back-button__icon" aria-hidden="true"></span>
			<?php esc_html_e( 'Torna alle Categorie Trasparenza', 'design_comuni_italia' ); ?>
		</a>
		<h2><?php esc_html_e( 'Dati della categoria', 'design_comuni_italia' ); ?></h2>
	</div>
	<?php
}

function dci_at_render_term_settings( $term = null ) {
	$meta = static function ( $key, $default = '' ) use ( $term ) {
		return $term ? get_term_meta( $term->term_id, $key, true ) : $default;
	};
	$roles = wp_roles()->roles;
	$excluded_roles = $meta( 'excluded_roles', [] );
	$excluded_roles = is_array( $excluded_roles ) ? $excluded_roles : [];
	$publication_fields = dci_trasparenza_publication_term_fields();
	?>
	<input type="hidden" name="dci_tipi_cat_amm_trasp_meta_form" value="1" />
	<div class="dci-at-term-settings">
		<fieldset class="dci-at-term-panel">
			<legend><?php esc_html_e( 'Pubblicazione', 'design_comuni_italia' ); ?></legend>
			<label class="dci-at-term-check">
				<input type="checkbox" name="visualizza_elemento" value="1" <?php checked( $meta( 'visualizza_elemento', '1' ), '1' ); ?> />
				<span><?php esc_html_e( 'Mostra la sezione nel portale', 'design_comuni_italia' ); ?></span>
			</label>
			<label class="dci-at-term-check">
				<input type="checkbox" name="<?php echo esc_attr( DCI_AT_SECTION_KEEP ); ?>" value="1" aria-labelledby="dci-at-keep-label" aria-describedby="dci-at-keep-help" <?php checked( $meta( DCI_AT_SECTION_KEEP ), '1' ); ?> />
				<span>
					<span id="dci-at-keep-label"><?php echo esc_html( $publication_fields[ DCI_AT_SECTION_KEEP ] ); ?></span>
					<small id="dci-at-keep-help"><?php esc_html_e( 'Estende la visibilità degli elementi pubblicati in questa sezione.', 'design_comuni_italia' ); ?></small>
				</span>
			</label>
			<label class="dci-at-term-check">
				<input type="checkbox" name="<?php echo esc_attr( DCI_AT_SECTION_REFERENCE_YEAR ); ?>" value="1" aria-labelledby="dci-at-year-label" aria-describedby="dci-at-year-help" <?php checked( $meta( DCI_AT_SECTION_REFERENCE_YEAR ), '1' ); ?> />
				<span>
					<span id="dci-at-year-label"><?php echo esc_html( $publication_fields[ DCI_AT_SECTION_REFERENCE_YEAR ] ); ?></span>
					<small id="dci-at-year-help"><?php esc_html_e( 'Per gli elementi senza anno di riferimento viene usato l’anno di pubblicazione.', 'design_comuni_italia' ); ?></small>
				</span>
			</label>
		</fieldset>

		<fieldset class="dci-at-term-panel">
			<legend><?php esc_html_e( 'Ordine e collegamento', 'design_comuni_italia' ); ?></legend>
			<div class="dci-at-term-field dci-at-term-order">
				<label for="dci-at-order"><?php esc_html_e( 'Ordinamento', 'design_comuni_italia' ); ?></label>
				<input id="dci-at-order" name="ordinamento" type="number" value="<?php echo esc_attr( $meta( 'ordinamento', '0' ) ); ?>" aria-describedby="dci-at-order-help" />
				<p id="dci-at-order-help"><?php esc_html_e( 'Determina la posizione della categoria nella mappa.', 'design_comuni_italia' ); ?></p>
			</div>
			<div data-dci-at-child-link>
				<div class="dci-at-term-field">
					<label for="dci-at-term-url"><?php esc_html_e( 'URL personalizzato', 'design_comuni_italia' ); ?></label>
					<input id="dci-at-term-url" name="term_url" type="url" placeholder="https://…" value="<?php echo esc_attr( $meta( 'term_url' ) ); ?>" aria-describedby="dci-at-url-help" />
					<p id="dci-at-url-help"><?php esc_html_e( 'Facoltativo. Porta chi visita la sottosezione all’indirizzo indicato.', 'design_comuni_italia' ); ?></p>
				</div>
				<label class="dci-at-term-check">
					<input type="checkbox" name="open_new_window" value="1" <?php checked( $meta( 'open_new_window' ), '1' ); ?> />
					<span><?php esc_html_e( 'Apri in nuova finestra', 'design_comuni_italia' ); ?></span>
				</label>
			</div>
		</fieldset>

		<fieldset class="dci-at-term-panel">
			<legend><?php esc_html_e( 'Normativa e avviso pubblico', 'design_comuni_italia' ); ?></legend>
			<div class="dci-at-term-field">
				<label for="dci-normativa"><?php esc_html_e( 'Riferimenti normativi', 'design_comuni_italia' ); ?></label>
				<textarea id="dci-normativa" name="normativa" rows="4" aria-describedby="dci-at-normativa-help"><?php echo esc_textarea( $meta( 'normativa' ) ); ?></textarea>
				<p id="dci-at-normativa-help"><?php esc_html_e( 'Puoi aggiornare i riferimenti anche da Aspetto → Ricarica Trasparenza.', 'design_comuni_italia' ); ?></p>
			</div>
			<label class="dci-at-term-check">
				<input type="checkbox" name="obbligo_non_applicabile" value="1" aria-controls="dci-at-not-applicable-message" aria-labelledby="dci-at-not-applicable-label" aria-describedby="dci-at-not-applicable-help" <?php checked( $meta( 'obbligo_non_applicabile' ), '1' ); ?> />
				<span>
					<span id="dci-at-not-applicable-label"><?php esc_html_e( 'Obbligo di pubblicazione non applicabile', 'design_comuni_italia' ); ?></span>
					<small id="dci-at-not-applicable-help"><?php esc_html_e( 'Mostra un avviso nella pagina pubblica e lascia consultabili i contenuti già pubblicati.', 'design_comuni_italia' ); ?></small>
				</span>
			</label>
			<div id="dci-at-not-applicable-message" class="dci-at-term-field">
				<label for="messaggio-obbligo-non-applicabile"><?php esc_html_e( 'Messaggio personalizzato', 'design_comuni_italia' ); ?></label>
				<textarea id="messaggio-obbligo-non-applicabile" name="messaggio_obbligo_non_applicabile" rows="3" aria-describedby="dci-at-message-help" placeholder="<?php echo esc_attr( dci_get_trasparenza_not_applicable_default_message() ); ?>"><?php echo esc_textarea( $meta( 'messaggio_obbligo_non_applicabile' ) ); ?></textarea>
				<p id="dci-at-message-help"><?php esc_html_e( 'Lascia vuoto per usare il messaggio predefinito.', 'design_comuni_italia' ); ?></p>
			</div>
		</fieldset>

		<fieldset class="dci-at-term-panel">
			<legend><?php esc_html_e( 'Ruoli esclusi', 'design_comuni_italia' ); ?></legend>
			<p class="dci-at-term-help"><?php esc_html_e( 'Seleziona i ruoli da escludere per questa categoria.', 'design_comuni_italia' ); ?></p>
			<div class="dci-at-term-roles">
				<?php foreach ( $roles as $key => $role ) { ?>
					<label class="dci-at-term-check">
						<input type="checkbox" name="excluded_roles[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $excluded_roles, true ) ); ?> />
						<span><?php echo esc_html( translate_user_role( $role['name'] ) ); ?></span>
					</label>
				<?php } ?>
			</div>
			<?php foreach ( array_diff( $excluded_roles, array_keys( $roles ) ) as $key ) { ?>
				<input type="hidden" name="excluded_roles[]" value="<?php echo esc_attr( $key ); ?>" />
			<?php } ?>
		</fieldset>
	</div>
	<?php
}


/**
 * 3. Salva metadati personalizzati
 */
add_action( 'created_tipi_cat_amm_trasp', 'dci_save_term_meta', 10, 2 );
add_action( 'edited_tipi_cat_amm_trasp',  'dci_save_term_meta', 10, 2 );
function dci_trasparenza_publication_term_fields() {
	return [
		DCI_AT_SECTION_KEEP           => __( 'Mostra anche gli elementi oltre i cinque anni', 'design_comuni_italia' ),
		DCI_AT_SECTION_REFERENCE_YEAR => __( 'Organizza per anno di riferimento', 'design_comuni_italia' ),
	];
}

function dci_save_term_meta( $term_id ) {
	if (
		empty( $_POST ) ||
		! isset( $_POST['dci_tipi_cat_amm_trasp_meta_form'] ) ||
		'1' !== $_POST['dci_tipi_cat_amm_trasp_meta_form'] ||
		! current_user_can( 'edit_term', $term_id )
	) {
		return;
	}

	update_term_meta( $term_id, 'ordinamento', isset( $_POST['ordinamento'] ) ? intval( $_POST['ordinamento'] ) : 0 );
	update_term_meta( $term_id, 'visualizza_elemento', isset( $_POST['visualizza_elemento'] ) ? '1' : '0' );
	update_term_meta( $term_id, 'term_url', isset( $_POST['term_url'] ) ? esc_url_raw( $_POST['term_url'] ) : '' );
	update_term_meta( $term_id, 'open_new_window', isset( $_POST['open_new_window'] ) ? '1' : '0' );
	update_term_meta( $term_id, 'obbligo_non_applicabile', isset( $_POST['obbligo_non_applicabile'] ) ? '1' : '0' );
	foreach ( dci_trasparenza_publication_term_fields() as $key => $label ) {
		update_term_meta( $term_id, $key, ( $_POST[$key] ?? '' ) === '1' ? '1' : '0' );
	}

	$normativa = isset( $_POST['normativa'] )
		? sanitize_textarea_field( wp_unslash( $_POST['normativa'] ) )
		: '';
	$normativa = mb_substr( $normativa, 0, 20000, 'UTF-8' );

	if ( '' !== $normativa ) {
		update_term_meta( $term_id, 'normativa', $normativa );
	} else {
		delete_term_meta( $term_id, 'normativa' );
	}

	$not_applicable_message = isset( $_POST['messaggio_obbligo_non_applicabile'] )
		? sanitize_textarea_field( wp_unslash( $_POST['messaggio_obbligo_non_applicabile'] ) )
		: '';
	$not_applicable_message = mb_substr( $not_applicable_message, 0, 2000, 'UTF-8' );

	if ( '' !== $not_applicable_message ) {
		update_term_meta( $term_id, 'messaggio_obbligo_non_applicabile', $not_applicable_message );
	} else {
		delete_term_meta( $term_id, 'messaggio_obbligo_non_applicabile' );
	}

	if ( isset( $_POST['excluded_roles'] ) && is_array( $_POST['excluded_roles'] ) ) {
		update_term_meta( $term_id, 'excluded_roles', array_map( 'sanitize_text_field', $_POST['excluded_roles'] ) );
	} else {
		delete_term_meta( $term_id, 'excluded_roles' );
	}
}

/**
 * 4. Colonne personalizzate
 */
add_filter('manage_edit-tipi_cat_amm_trasp_columns', 'dci_custom_column_order');
function dci_custom_column_order($columns) {
    $new_columns = [];
    $labels = [
        'name' => __('Categoria', 'design_comuni_italia'),
        'description' => __('Descrizione', 'design_comuni_italia'),
        'posts' => __('Elementi', 'design_comuni_italia'),
    ];

    foreach ($columns as $key => $label) {
        $new_columns[$key] = $labels[$key] ?? $label;
        if ($key === 'name') {
            $new_columns['ordinamento'] = __('Ordine', 'design_comuni_italia');
            $new_columns['visualizza_item'] = __('Pubblicazione', 'design_comuni_italia');
            $new_columns['term_url'] = __('URL', 'design_comuni_italia');
        }
    }

    return $new_columns;
}

add_filter( 'manage_tipi_cat_amm_trasp_custom_column', 'dci_show_custom_columns', 10, 3 );
function dci_show_custom_columns( $out, $column, $term_id ) {
	switch ( $column ) {
		case 'ordinamento':
			$val = get_term_meta( $term_id, 'ordinamento', true );
			return $val !== '' ? esc_html( $val ) : '&mdash;';
		case 'visualizza_item':
			$visible = in_array( get_term_meta( $term_id, 'visualizza_elemento', true ), [ '', '1' ], true );
			$labels = [
				'obbligo_non_applicabile'     => __( 'Obbligo non applicabile', 'design_comuni_italia' ),
				DCI_AT_SECTION_KEEP           => __( 'Oltre cinque anni', 'design_comuni_italia' ),
				DCI_AT_SECTION_REFERENCE_YEAR => __( 'Per anno di riferimento', 'design_comuni_italia' ),
			];
			$badges = '<span class="dci-at-term-badge ' . ( $visible ? 'is-visible' : 'is-unlisted' ) . '">'
				. esc_html( $visible ? __( 'Visibile', 'design_comuni_italia' ) : __( 'Nascosta', 'design_comuni_italia' ) ) . '</span>';
			foreach ( $labels as $key => $label ) {
				if ( '1' === get_term_meta( $term_id, $key, true ) ) {
					$badges .= '<span class="dci-at-term-badge">' . esc_html( $label ) . '</span>';
				}
			}
			return '<div class="dci-at-term-badges">' . $badges . '</div>';
		case 'term_url':
			$term_url = get_term_meta( $term_id, 'term_url', true );
			$open_new_window = get_term_meta( $term_id, 'open_new_window', true );
			if ( $term_url ) {
				$target = $open_new_window ? ' target="_blank" rel="noopener"' : '';
				$label = wp_parse_url( $term_url, PHP_URL_HOST ) ?: __( 'Apri collegamento', 'design_comuni_italia' );
				return '<a class="dci-at-term-url" href="' . esc_url( $term_url ) . '" title="' . esc_attr( $term_url ) . '"' . $target . '>' . esc_html( $label ) . '</a>';
			}
			return '&mdash;';
	}
	return $out;
}

/**
 * Helpers per statistiche e filtri della tassonomia Trasparenza.
 */
function dci_normalize_tipi_cat_amm_trasp_admin_name( $name ) {
	if ( function_exists( 'dci_normalize_trasparenza_term_name' ) ) {
		return dci_normalize_trasparenza_term_name( $name );
	}

	return preg_replace( '/\s+/u', ' ', trim( (string) $name ) );
}

function dci_flatten_tipi_cat_amm_trasp_expected_paths( $terms, $parent_path = '' ) {
	$paths = [];

	foreach ( $terms as $key => $children ) {
		if ( is_int( $key ) ) {
			$term_name = $children;
			$children  = [];
		} else {
			$term_name = $key;
		}

		$current_name = dci_normalize_tipi_cat_amm_trasp_admin_name( $term_name );
		$current_path = '' !== $parent_path ? $parent_path . ' > ' . $current_name : $current_name;
		$paths[]      = mb_strtolower( $current_path );

		if ( ! empty( $children ) && is_array( $children ) ) {
			$paths = array_merge(
				$paths,
				dci_flatten_tipi_cat_amm_trasp_expected_paths( $children, $current_path )
			);
		}
	}

	return $paths;
}

function dci_get_tipi_cat_amm_trasp_term_path( $term ) {
	$parts = [ dci_normalize_tipi_cat_amm_trasp_admin_name( $term->name ) ];
	$parent_id = (int) $term->parent;

	while ( $parent_id > 0 ) {
		$parent = get_term( $parent_id, 'tipi_cat_amm_trasp' );
		if ( ! $parent || is_wp_error( $parent ) ) {
			break;
		}

		array_unshift( $parts, dci_normalize_tipi_cat_amm_trasp_admin_name( $parent->name ) );
		$parent_id = (int) $parent->parent;
	}

	return mb_strtolower( implode( ' > ', $parts ) );
}

function dci_get_tipi_cat_amm_trasp_admin_stats() {
	static $stats_cache = null;

	if ( is_array( $stats_cache ) ) {
		return $stats_cache;
	}

	remove_filter( 'terms_clauses', 'dci_filter_tipi_cat_amm_trasp_admin_terms', 15 );

	$terms = get_terms(
		[
			'taxonomy'   => 'tipi_cat_amm_trasp',
			'hide_empty' => false,
		]
	);

	add_filter( 'terms_clauses', 'dci_filter_tipi_cat_amm_trasp_admin_terms', 15, 3 );

	$stats = [
		'total'         => 0,
		'visible'       => 0,
		'hidden'        => 0,
		'with_url'      => 0,
		'with_url_ids'  => [],
		'duplicate_ids' => [],
		'extra_ids'     => [],
	];

	if ( is_wp_error( $terms ) ) {
		$stats_cache = $stats;
		return $stats_cache;
	}

	$stats['total'] = count( $terms );
	$duplicate_map = [];
	$nodes = [];

	foreach ( $terms as $term ) {
		$visible = (string) get_term_meta( $term->term_id, 'visualizza_elemento', true );
		$visible = '' === $visible ? '1' : $visible;

		if ( '1' === $visible ) {
			$stats['visible']++;
		} else {
			$stats['hidden']++;
		}

		$term_url = trim( (string) get_term_meta( $term->term_id, 'term_url', true ) );
		if ( '' !== $term_url ) {
			$stats['with_url']++;
			$stats['with_url_ids'][] = (int) $term->term_id;
		}

		$normalized_name = mb_strtolower( dci_normalize_tipi_cat_amm_trasp_admin_name( $term->name ) );
		if ( ! isset( $duplicate_map[ $normalized_name ] ) ) {
			$duplicate_map[ $normalized_name ] = [];
		}
		$duplicate_map[ $normalized_name ][] = (int) $term->term_id;

		$nodes[(int) $term->term_id] = [
			'name'   => $term->name,
			'parent' => (int) $term->parent,
		];
	}
	if ( function_exists( 'dci_tipi_cat_amm_trasp_array' ) ) {
		$stats['extra_ids'] = dci_at_extra_section_ids( $nodes, dci_tipi_cat_amm_trasp_array() );
	}

	foreach ( $duplicate_map as $ids ) {
		if ( count( $ids ) > 1 ) {
			$stats['duplicate_ids'] = array_merge( $stats['duplicate_ids'], $ids );
		}
	}

	$stats['duplicate_ids'] = array_values( array_unique( array_map( 'intval', $stats['duplicate_ids'] ) ) );
	$stats['extra_ids']     = array_values( array_unique( array_map( 'intval', $stats['extra_ids'] ) ) );
	$stats['with_url_ids']  = array_values( array_unique( array_map( 'intval', $stats['with_url_ids'] ) ) );

	$stats_cache = $stats;
	return $stats_cache;
}

function dci_get_tipi_cat_amm_trasp_matching_ids_by_visibility( $visibility ) {
	static $matching_ids_cache = [];

	$visibility = (string) $visibility;
	if ( isset( $matching_ids_cache[ $visibility ] ) ) {
		return $matching_ids_cache[ $visibility ];
	}

	remove_filter( 'terms_clauses', 'dci_filter_tipi_cat_amm_trasp_admin_terms', 15 );

	$terms = get_terms(
		[
			'taxonomy'   => 'tipi_cat_amm_trasp',
			'hide_empty' => false,
		]
	);

	add_filter( 'terms_clauses', 'dci_filter_tipi_cat_amm_trasp_admin_terms', 15, 3 );

	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		$matching_ids_cache[ $visibility ] = [];
		return $matching_ids_cache[ $visibility ];
	}

	$matching_ids = [];

	foreach ( $terms as $term ) {
		$current_visibility = (string) get_term_meta( $term->term_id, 'visualizza_elemento', true );
		$current_visibility = '' === $current_visibility ? '1' : $current_visibility;

		if ( (string) $visibility === $current_visibility ) {
			$matching_ids[] = (int) $term->term_id;

			$ancestor_ids = get_ancestors( $term->term_id, 'tipi_cat_amm_trasp', 'taxonomy' );
			if ( ! empty( $ancestor_ids ) ) {
				$matching_ids = array_merge( $matching_ids, array_map( 'intval', $ancestor_ids ) );
			}
		}
	}

	$matching_ids_cache[ $visibility ] = array_values( array_unique( $matching_ids ) );
	return $matching_ids_cache[ $visibility ];
}

function dci_expand_tipi_cat_amm_trasp_ids_with_ancestors( $term_ids ) {
	$expanded_ids = array_map( 'intval', (array) $term_ids );

	foreach ( $expanded_ids as $term_id ) {
		$ancestor_ids = get_ancestors( $term_id, 'tipi_cat_amm_trasp', 'taxonomy' );
		if ( ! empty( $ancestor_ids ) ) {
			$expanded_ids = array_merge( $expanded_ids, array_map( 'intval', $ancestor_ids ) );
		}
	}

	return array_values( array_unique( $expanded_ids ) );
}


function dci_current_user_can_reset_empty_tipi_cat_amm_trasp_terms() {
	return 1 === (int) get_current_user_id() && current_user_can( 'manage_options' );
}

function dci_tipi_cat_amm_trasp_term_has_objects_in_tree( $term_id ) {
	$term_id  = (int) $term_id;
	$term_ids = [ $term_id ];
	$children = get_term_children( $term_id, 'tipi_cat_amm_trasp' );

	if ( is_wp_error( $children ) ) {
		return true;
	}

	if ( ! empty( $children ) ) {
		$term_ids = array_merge( $term_ids, array_map( 'intval', $children ) );
	}

	$object_ids = get_objects_in_term( array_values( array_unique( $term_ids ) ), 'tipi_cat_amm_trasp' );

	if ( is_wp_error( $object_ids ) ) {
		return true;
	}

	return ! empty( $object_ids );
}

function dci_reset_empty_tipi_cat_amm_trasp_terms() {
	$results = [
		'deleted' => 0,
		'skipped' => 0,
		'failed'  => 0,
	];

	remove_filter( 'terms_clauses', 'dci_filter_tipi_cat_amm_trasp_admin_terms', 15 );

	$terms = get_terms(
		[
			'taxonomy'   => 'tipi_cat_amm_trasp',
			'hide_empty' => false,
		]
	);

	add_filter( 'terms_clauses', 'dci_filter_tipi_cat_amm_trasp_admin_terms', 15, 3 );

	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return $results;
	}

	usort(
		$terms,
		function ( $term_a, $term_b ) {
			$depth_a = count( get_ancestors( $term_a->term_id, 'tipi_cat_amm_trasp', 'taxonomy' ) );
			$depth_b = count( get_ancestors( $term_b->term_id, 'tipi_cat_amm_trasp', 'taxonomy' ) );

			return $depth_b <=> $depth_a;
		}
	);

	foreach ( $terms as $term ) {
		$current_term = get_term( $term->term_id, 'tipi_cat_amm_trasp' );
		if ( ! $current_term || is_wp_error( $current_term ) ) {
			continue;
		}

		if ( dci_tipi_cat_amm_trasp_term_has_objects_in_tree( $current_term->term_id ) ) {
			$results['skipped']++;
			continue;
		}

		$deleted = wp_delete_term( $current_term->term_id, 'tipi_cat_amm_trasp' );
		if ( is_wp_error( $deleted ) || false === $deleted ) {
			$results['failed']++;
			continue;
		}

		$results['deleted']++;
	}

	return $results;
}

add_action( 'admin_post_dci_reset_empty_tipi_cat_amm_trasp_terms', 'dci_handle_reset_empty_tipi_cat_amm_trasp_terms' );
function dci_handle_reset_empty_tipi_cat_amm_trasp_terms() {
	if ( ! dci_current_user_can_reset_empty_tipi_cat_amm_trasp_terms() ) {
		wp_die(
			esc_html__( 'Non hai i permessi per eseguire questa operazione.', 'design_comuni_italia' ),
			'',
			[ 'response' => 403 ]
		);
	}

	check_admin_referer( 'dci_reset_empty_tipi_cat_amm_trasp_terms' );

	$results = dci_reset_empty_tipi_cat_amm_trasp_terms();
	set_transient( 'dci_reset_empty_tipi_cat_amm_trasp_terms_' . get_current_user_id(), $results, MINUTE_IN_SECONDS );

	$post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'elemento_trasparenza';
	$redirect = add_query_arg(
		[
			'taxonomy'              => 'tipi_cat_amm_trasp',
			'post_type'             => $post_type,
			'dci_empty_terms_reset' => '1',
		],
		admin_url( 'edit-tags.php' )
	);

	wp_safe_redirect( $redirect );
	exit;
}

/**
 * 5. Filtri admin nella lista termini della tassonomia
 */
add_action( 'all_admin_notices', 'dci_render_tipi_cat_amm_trasp_admin_filters' );
function dci_render_tipi_cat_amm_trasp_admin_filters() {
	$screen = get_current_screen();
	if ( ! $screen || 'edit-tags' !== $screen->base || 'tipi_cat_amm_trasp' !== $screen->taxonomy ) {
		return;
	}

	$base_url = add_query_arg(
		[ 'taxonomy' => $screen->taxonomy, 'post_type' => 'elemento_trasparenza' ],
		admin_url( 'edit-tags.php' )
	);
	$stats = dci_get_tipi_cat_amm_trasp_admin_stats();
	$can_reset = dci_current_user_can_reset_empty_tipi_cat_amm_trasp_terms();
	if ( $can_reset && isset( $_GET['dci_empty_terms_reset'] ) ) {
		$transient = 'dci_reset_empty_tipi_cat_amm_trasp_terms_' . get_current_user_id();
		$result = get_transient( $transient );
		delete_transient( $transient );
		if ( is_array( $result ) ) {
			$type = $result['failed'] ? ( $result['deleted'] ? 'warning' : 'error' ) : ( $result['deleted'] ? 'success' : 'info' );
			?>
			<div class="notice notice-<?php echo esc_attr( $type ); ?>" data-dci-at-feedback>
				<p><?php
					/* translators: 1: deleted categories, 2: categories with content, 3: failed deletions. */
					echo esc_html( sprintf(
						__( 'Pulizia delle categorie vuote. Eliminate: %1$d. Mantenute perché contengono elementi: %2$d. Errori: %3$d.', 'design_comuni_italia' ),
						(int) $result['deleted'],
						(int) $result['skipped'],
						(int) $result['failed']
					) );
				?></p>
			</div>
			<?php
		}
	}

	$filters = [
		[ __( 'Tutte le categorie', 'design_comuni_italia' ), 'category', $stats['total'], [] ],
		[ __( 'Visibili', 'design_comuni_italia' ), 'visibility', $stats['visible'], [ 'filter_visualizza' => '1' ] ],
		[ __( 'Nascoste', 'design_comuni_italia' ), 'hidden', $stats['hidden'], [ 'filter_visualizza' => '0' ] ],
		[ __( 'Con collegamento', 'design_comuni_italia' ), 'admin-links', $stats['with_url'], [ 'filter_url' => '1' ] ],
		[ __( 'Possibili duplicati', 'design_comuni_italia' ), 'admin-page', count( $stats['duplicate_ids'] ), [ 'filter_duplicates' => '1' ] ],
	];
	if ( 1 === get_current_user_id() ) {
		$filters[] = [ __( 'Voci extra', 'design_comuni_italia' ), 'plus-alt2', count( $stats['extra_ids'] ), [ 'filter_extra' => '1' ] ];
	}

	$filter_keys = [ 'filter_visualizza', 'filter_url', 'filter_duplicates', 'filter_extra' ];
	$active_filters = [];
	foreach ( $filter_keys as $key ) {
		$value = isset( $_GET[$key] ) && is_string( $_GET[$key] ) ? sanitize_text_field( wp_unslash( $_GET[$key] ) ) : '';
		if ( '' !== $value ) {
			$active_filters[$key] = $value;
		}
	}
	?>
	<section id="dci-at-term-toolbar" class="dci-at-term-toolbar" aria-labelledby="dci-at-term-toolbar-title">
		<h2 id="dci-at-term-toolbar-title"><?php esc_html_e( 'Filtra le categorie', 'design_comuni_italia' ); ?></h2>
		<nav class="dci-at-term-filters" aria-labelledby="dci-at-term-toolbar-title">
			<?php foreach ( $filters as [ $label, $icon, $count, $args ] ) { ?>
				<a class="dci-at-term-filter" href="<?php echo esc_url( add_query_arg( $args, $base_url ) ); ?>" <?php if ( $args === $active_filters ) { ?>aria-current="page"<?php } ?>>
					<span class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
					<span class="dci-at-term-filter__label"><?php echo esc_html( $label ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( $count ) ); ?></strong>
				</a>
			<?php } ?>
		</nav>

		<?php if ( function_exists( 'dci_at_render_existing_term_lookup' ) ) { dci_at_render_existing_term_lookup(); } ?>

		<?php if ( $can_reset ) { ?>
			<details class="dci-at-term-maintenance">
				<summary><?php esc_html_e( 'Manutenzione delle categorie', 'design_comuni_italia' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="dci_reset_empty_tipi_cat_amm_trasp_terms" />
					<input type="hidden" name="post_type" value="elemento_trasparenza" />
					<?php wp_nonce_field( 'dci_reset_empty_tipi_cat_amm_trasp_terms' ); ?>
					<p class="description"><?php esc_html_e( 'Elimina solo le categorie prive di elementi anche nelle loro sottocategorie.', 'design_comuni_italia' ); ?></p>
					<button
						type="submit"
						class="button dci-at-term-danger"
						onclick="return confirm('<?php echo esc_js( __( 'Confermi l’eliminazione delle categorie vuote?', 'design_comuni_italia' ) ); ?>');"
					>
						<?php esc_html_e( 'Elimina categorie vuote', 'design_comuni_italia' ); ?>
					</button>
				</form>
			</details>
		<?php } ?>
	</section>
	<?php
}

add_filter( 'terms_clauses', 'dci_filter_tipi_cat_amm_trasp_admin_terms', 15, 3 );
function dci_filter_tipi_cat_amm_trasp_admin_terms( $clauses, $taxonomies, $args ) {
	global $wpdb, $pagenow;

	if ( 'edit-tags.php' !== $pagenow ) {
		return $clauses;
	}

	if ( ! in_array( 'tipi_cat_amm_trasp', (array) $taxonomies, true ) ) {
		return $clauses;
	}

	$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_key( $_GET['taxonomy'] ) : '';
	if ( 'tipi_cat_amm_trasp' !== $taxonomy ) {
		return $clauses;
	}

	$filter_visualizza = isset( $_GET['filter_visualizza'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_visualizza'] ) ) : '';
	$filter_url        = isset( $_GET['filter_url'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_url'] ) ) : '';
	$filter_duplicates = isset( $_GET['filter_duplicates'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_duplicates'] ) ) : '';
	$filter_extra      = isset( $_GET['filter_extra'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_extra'] ) ) : '';

	if ( ! in_array( $filter_visualizza, [ '', '0', '1' ], true ) ) {
		$filter_visualizza = '';
	}

	if ( ! in_array( $filter_duplicates, [ '', '1' ], true ) ) {
		$filter_duplicates = '';
	}

	if ( ! in_array( $filter_url, [ '', '1' ], true ) ) {
		$filter_url = '';
	}

	if ( 1 !== (int) get_current_user_id() ) {
		$filter_extra = '';
	} elseif ( ! in_array( $filter_extra, [ '', '1' ], true ) ) {
		$filter_extra = '';
	}

	if ( '' === $filter_visualizza && '' === $filter_url && '' === $filter_duplicates && '' === $filter_extra ) {
		return $clauses;
	}

	if ( '' !== $filter_visualizza ) {
		$clauses['join'] .= "
			LEFT JOIN {$wpdb->termmeta} tm_filter_vis
				ON tm_filter_vis.term_id = t.term_id
				AND tm_filter_vis.meta_key = 'visualizza_elemento'
		";
	}

	if ( '1' === $filter_visualizza ) {
		$visible_ids = dci_get_tipi_cat_amm_trasp_matching_ids_by_visibility( '1' );
		if ( empty( $visible_ids ) ) {
			$clauses['where'] .= " AND 1 = 0";
		} else {
			$clauses['where'] .= " AND t.term_id IN (" . implode( ',', array_map( 'intval', $visible_ids ) ) . ")";
		}
	} elseif ( '0' === $filter_visualizza ) {
		$hidden_ids = dci_get_tipi_cat_amm_trasp_matching_ids_by_visibility( '0' );
		if ( empty( $hidden_ids ) ) {
			$clauses['where'] .= " AND 1 = 0";
		} else {
			$clauses['where'] .= " AND t.term_id IN (" . implode( ',', array_map( 'intval', $hidden_ids ) ) . ")";
		}
	}

	if ( '1' === $filter_duplicates ) {
		$stats = dci_get_tipi_cat_amm_trasp_admin_stats();
		$duplicate_ids = dci_expand_tipi_cat_amm_trasp_ids_with_ancestors( $stats['duplicate_ids'] );
		if ( empty( $duplicate_ids ) ) {
			$clauses['where'] .= " AND 1 = 0";
		} else {
			$clauses['where'] .= " AND t.term_id IN (" . implode( ',', array_map( 'intval', $duplicate_ids ) ) . ")";
		}
	}

	if ( '1' === $filter_url ) {
		$stats = dci_get_tipi_cat_amm_trasp_admin_stats();
		$with_url_ids = dci_expand_tipi_cat_amm_trasp_ids_with_ancestors( $stats['with_url_ids'] );
		if ( empty( $with_url_ids ) ) {
			$clauses['where'] .= " AND 1 = 0";
		} else {
			$clauses['where'] .= " AND t.term_id IN (" . implode( ',', array_map( 'intval', $with_url_ids ) ) . ")";
		}
	}

	if ( '1' === $filter_extra ) {
		$stats = dci_get_tipi_cat_amm_trasp_admin_stats();
		$extra_ids = dci_expand_tipi_cat_amm_trasp_ids_with_ancestors( $stats['extra_ids'] );
		if ( empty( $extra_ids ) ) {
			$clauses['where'] .= " AND 1 = 0";
		} else {
			$clauses['where'] .= " AND t.term_id IN (" . implode( ',', array_map( 'intval', $extra_ids ) ) . ")";
		}
	}

	return $clauses;
}

/**
 * 5. Esclude i termini invisibili o non accessibili per ruolo corrente (solo nuova creazione elemento)
 */
add_filter( 'terms_clauses', 'dci_hide_invisible_or_restricted_terms', 10, 3 );
function dci_hide_invisible_or_restricted_terms( $clauses, $taxonomies, $args ) {
	if ( ! in_array( 'tipi_cat_amm_trasp', (array) $taxonomies, true ) ) {
		return $clauses;
	}

	if ( ! is_admin() ) {
		return $clauses;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || $screen->base !== 'post' || $screen->action !== 'add' || $screen->post_type !== 'elemento_trasparenza' ) {
		return $clauses;
	}

	global $wpdb;

	if ( false === strpos( $clauses['join'], 'termmeta' ) ) {
		$clauses['join'] .= "
			LEFT JOIN {$wpdb->termmeta} tm_vis
				ON tm_vis.term_id = t.term_id
				AND tm_vis.meta_key = 'visualizza_elemento'
			LEFT JOIN {$wpdb->termmeta} tm_roles
				ON tm_roles.term_id = t.term_id
				AND tm_roles.meta_key = 'excluded_roles'
		";
	}

	$current_user = wp_get_current_user();
	$user_roles = (array) $current_user->roles;

	$role_checks = [];
	foreach ( $user_roles as $role ) {
		$role_checks[] = $wpdb->prepare( "tm_roles.meta_value NOT LIKE %s", '%' . $wpdb->esc_like( $role ) . '%' );
	}
	$roles_condition = ! empty( $role_checks ) ? ' AND ( tm_roles.meta_value IS NULL OR (' . implode( ' AND ', $role_checks ) . ') )' : '';

	$clauses['where'] .= "
		AND (
			tm_vis.meta_value IS NULL
			OR tm_vis.meta_value = ''
			OR tm_vis.meta_value = '1'
		)
		$roles_condition
	";

	return $clauses;
}
