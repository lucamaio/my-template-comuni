<?php
/** Spostamento controllato delle sole associazioni alla tassonomia Trasparenza. */
if (!defined('ABSPATH')) {
    exit;
}

function dci_at_bulk_move_allowed() {
    $taxonomy = get_taxonomy('tipi_cat_amm_trasp');
    return 1 === (int) get_current_user_id()
        && in_array('administrator', (array) wp_get_current_user()->roles, true)
        && current_user_can('manage_options')
        && $taxonomy
        && current_user_can($taxonomy->cap->assign_terms);
}

add_action('manage_posts_extra_tablenav', 'dci_at_bulk_move_controls');
function dci_at_bulk_move_controls($which) {
    $screen = get_current_screen();
    if (!$screen || 'edit-elemento_trasparenza' !== $screen->id || 'top' !== $which || !dci_at_bulk_move_allowed()) {
        return;
    }
    $options = dci_get_visible_amministrazione_terms();
    $terms = get_terms(array('taxonomy' => 'tipi_cat_amm_trasp', 'hide_empty' => false));
    $entries = is_wp_error($terms) ? array() : dci_at_get_admin_category_tree($terms);
    $term_map = array();
    if (!is_wp_error($terms)) {
        foreach ($terms as $term) {
            $term_map[(int) $term->term_id] = $term;
        }
        update_termmeta_cache(array_keys($term_map));
    }
    $custom_types = dci_elemento_trasparenza_get_custom_type_terms();
    $automatic = dci_trasparenza_internal_custom_sections_enabled();
    $political_slugs = array('il-sindaco', 'sindaco', 'giunta-comunale', 'consiglio-comunale');
    ?>
    <button type="button" class="button dci-at-move-trigger" id="dci-at-move-trigger" aria-haspopup="dialog" aria-controls="dci-at-bulk-move" hidden disabled>
        <span class="dci-at-move-trigger-icon" aria-hidden="true"></span>
        <span><?php esc_html_e('Sposta in un’altra sezione', 'design_comuni_italia'); ?></span>
        <span id="dci-at-move-trigger-count" class="dci-at-move-trigger-count" aria-hidden="true">0</span>
    </button>
    <dialog id="dci-at-bulk-move" class="dci-at-move-dialog" aria-labelledby="dci-at-bulk-move-title">
        <header class="dci-at-move-header">
            <div class="dci-at-move-heading-icon" data-icon="move"></div>
            <div class="dci-at-move-heading">
                <h2 id="dci-at-bulk-move-title">Sposta in un’altra sezione</h2>
                <p>Seleziona una destinazione, verifica il riepilogo e conferma.</p>
            </div>
            <button type="button" class="dci-at-move-button" data-close aria-label="Chiudi"><span data-icon="close"></span></button>
        </header>
        <div class="dci-at-move-steps" aria-label="Fasi dello spostamento">
            <span data-step="1">1. Destinazione</span><span data-step="2">2. Riepilogo e conferma</span><span data-step="3">3. Esito</span>
        </div>
        <div class="dci-at-move-body">
            <p id="dci-at-move-error" role="alert" hidden></p>
            <section id="dci-at-move-choose">
                <div class="dci-at-move-columns">
                    <aside class="dci-at-move-side">
                        <h3>Elementi selezionati</h3><strong id="dci-at-move-total">0</strong>
                        <p>Massimo 50 per operazione. Contenuti e allegati non vengono modificati.</p>
                        <hr><h3>Destinazione</h3><p id="dci-at-move-destination">Nessuna sezione selezionata</p>
                        <hr><p>Le sezioni nascoste, personalizzate, esterne o non applicabili sono mostrate a scopo informativo e non sono selezionabili.</p>
                    </aside>
                    <div class="dci-at-move-tree-panel">
                        <label class="dci-at-move-search"><span data-icon="search"></span><span class="screen-reader-text">Cerca una sezione</span><input id="dci-at-move-search" type="search" placeholder="Cerca una sezione…"></label>
                        <div id="dci-at-move-tree" role="group" aria-label="Sezione di destinazione"></div>
                    </div>
                </div>
            </section>
            <section id="dci-at-move-review" hidden>
                <h3>Riepilogo dello spostamento</h3>
                <div class="dci-at-move-review-summary" id="dci-at-move-review-summary"></div>
                <div class="dci-at-move-table-scroll"><table><thead><tr><th>Elemento</th><th>Sezioni di origine</th><th>Destinazione / stato</th></tr></thead><tbody id="dci-at-move-review-rows"></tbody></table></div>
                <label class="dci-at-move-confirm"><input id="dci-at-move-confirm" type="checkbox"><span>Confermo di voler sostituire le associazioni delle sezioni indicate per gli elementi idonei.</span></label>
            </section>
            <section id="dci-at-move-progress" hidden>
                <h3 id="dci-at-move-progress-title">Spostamento in corso</h3>
                <div class="dci-at-move-progress-head"><span id="dci-at-move-spinner" class="dci-at-move-spinner" aria-hidden="true"></span><strong id="dci-at-move-percent">0%</strong><span id="dci-at-move-progress-label" role="status">Avvio operazione…</span></div>
                <progress id="dci-at-move-bar" max="100" value="0" aria-label="Avanzamento spostamento"></progress>
                <div id="dci-at-move-progress-counts" class="dci-at-move-review-summary"></div>
                <div class="dci-at-move-table-scroll"><table><thead><tr><th>Elemento</th><th>Origine → Destinazione</th><th>Esito</th></tr></thead><tbody id="dci-at-move-result-rows"></tbody></table></div>
            </section>
        </div>
        <footer class="dci-at-move-footer">
            <button type="button" class="dci-at-move-button" id="dci-at-move-back" hidden>Indietro</button>
            <span class="dci-at-move-spacer"></span>
            <button type="button" class="dci-at-move-button" data-close id="dci-at-move-cancel">Annulla</button>
            <button type="button" class="dci-at-move-button primary" id="dci-at-move-next" disabled>Verifica spostamento</button>
            <button type="button" class="dci-at-move-button primary" id="dci-at-move-apply" hidden disabled><span data-icon="check"></span> Conferma e sposta</button>
            <button type="button" class="dci-at-move-button primary" id="dci-at-move-finish" hidden>Aggiorna elenco</button>
        </footer>
    </dialog>
    <select id="dci-at-move-source" hidden disabled aria-hidden="true" tabindex="-1">
        <?php foreach ($entries as $entry) :
            $id = $entry['id'];
            $term = $term_map[$id];
            $hidden = !in_array((string) get_term_meta($id, 'visualizza_elemento', true), array('', '1'), true);
            $external = '' !== trim((string) get_term_meta($id, 'term_url', true));
            $political = $automatic && (in_array($term->slug, $political_slugs, true) || in_array(sanitize_title($term->name), $political_slugs, true));
            $custom = (isset($custom_types[$term->name]) || $political) && dci_at_is_mapped_section($term);
            $available = isset($options[$id]) && '1' !== (string) get_term_meta($id, 'obbligo_non_applicabile', true);
            ?>
            <option value="<?php echo esc_attr($id); ?>" data-level="<?php echo esc_attr($entry['level']); ?>" data-path="<?php echo esc_attr($entry['path']); ?>" data-hidden="<?php echo $hidden ? '1' : '0'; ?>" data-custom="<?php echo $custom ? '1' : '0'; ?>" data-external="<?php echo $external ? '1' : '0'; ?>" <?php disabled(!$available); ?>><?php echo esc_html($entry['name']); ?></option>
        <?php endforeach; ?>
    </select>
    <noscript><p>Per usare “Sposta in un’altra sezione” è necessario abilitare JavaScript.</p></noscript>
    <?php
}

add_action('admin_enqueue_scripts', 'dci_at_bulk_move_assets');
function dci_at_bulk_move_assets() {
    $screen = get_current_screen();
    if (!$screen || 'edit-elemento_trasparenza' !== $screen->id || !dci_at_bulk_move_allowed()) {
        return;
    }
    $base = get_template_directory();
    $uri = get_template_directory_uri();
    $js = '/inc/admin-js/trasparenza-bulk-move.js';
    $css = '/inc/admin-css/trasparenza-bulk-move.css';
    wp_enqueue_script('dci-at-bulk-move', $uri . $js, array(), filemtime($base . $js), true);
    wp_enqueue_style('dci-at-bulk-move', $uri . $css, array(), filemtime($base . $css));
    wp_localize_script('dci-at-bulk-move', 'dciAtMove', array(
        'url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('dci_at_move_guided'),
    ));
}

/** Legge gli ID effettivi dal database, senza usare cache delle relazioni. */
function dci_at_bulk_move_term_ids($post_id) {
    $ids = wp_get_object_terms($post_id, 'tipi_cat_amm_trasp', array('fields' => 'ids'));
    if (is_wp_error($ids)) {
        return $ids;
    }
    $ids = array_values(array_unique(array_map('intval', $ids)));
    sort($ids);
    return $ids;
}

/**
 * Sposta un elemento già autorizzato. La destinazione viene aggiunta e riletta
 * prima di rimuovere le vecchie associazioni: un inserimento fallito non le perde.
 * Il metadato conserva la situazione precedente all'ultimo tentativo, per recupero.
 */
function dci_at_bulk_move_one($post_id, $target_id, $expected_before = null) {
    $before = dci_at_bulk_move_term_ids($post_id);
    if (is_wp_error($before)) {
        return 'failed';
    }
    if (null !== $expected_before && $before !== $expected_before) {
        return 'changed';
    }
    if (array($target_id) === $before) {
        return 'unchanged';
    }
    $target = get_term($target_id, 'tipi_cat_amm_trasp');
    if (dci_at_section_flag($target, DCI_AT_SECTION_REFERENCE_YEAR)
        && !dci_at_parse_year(get_post_meta($post_id, DCI_AT_POST_REFERENCE_YEAR, true))) {
        return 'missing_year';
    }

    $backup = array(
        'term_ids' => $before,
        'target_id' => $target_id,
        'user_id' => get_current_user_id(),
        'created_at' => gmdate('c'),
        'operation_id' => wp_generate_uuid4(),
    );
    if (!update_post_meta($post_id, '_dci_at_last_section_move', $backup)) {
        return 'failed';
    }

    $added = wp_add_object_terms($post_id, array($target_id), 'tipi_cat_amm_trasp');
    $after_add = dci_at_bulk_move_term_ids($post_id);
    if (is_wp_error($added) || is_wp_error($after_add) || !in_array($target_id, $after_add, true)) {
        return 'failed';
    }

    // Se le associazioni sono cambiate nel frattempo, non rimuovere nulla.
    $expected = array_values(array_unique(array_merge($before, array($target_id))));
    sort($expected);
    if ($after_add !== $expected) {
        return 'failed';
    }

    $old_ids = array_values(array_diff($before, array($target_id)));
    if ($old_ids) {
        wp_remove_object_terms($post_id, $old_ids, 'tipi_cat_amm_trasp');
    }
    $after = dci_at_bulk_move_term_ids($post_id);
    if (array($target_id) !== $after) {
        // Recupero conservativo: riaggiunge le origini senza cancellare altro.
        if ($before) {
            wp_add_object_terms($post_id, $before, 'tipi_cat_amm_trasp');
        }
        return 'failed';
    }
    return 'moved';
}

/** L'azione massiva non può più scrivere senza l'anteprima confermata. */
add_filter('handle_bulk_actions-edit-elemento_trasparenza', 'dci_at_bulk_move_handle', 10, 3);
function dci_at_bulk_move_handle($redirect, $action, $post_ids) {
    if ('dci_at_move_section' !== $action) {
        return $redirect;
    }
    if (!dci_at_bulk_move_allowed()) {
        wp_die('Non hai i permessi per spostare gli elementi.', '', array('response' => 403));
    }
    check_admin_referer('bulk-posts');
    return add_query_arg('dci_at_move_status', 'confirm', $redirect);
}

function dci_at_bulk_move_ajax_auth() {
    if (!dci_at_bulk_move_allowed() || !check_ajax_referer('dci_at_move_guided', 'nonce', false)) {
        wp_send_json_error(array('message' => 'Autorizzazione non valida. Ricarica la pagina.'), 403);
    }
}

function dci_at_bulk_move_target($id) {
    $options = dci_get_visible_amministrazione_terms();
    $term = $id ? get_term($id, 'tipi_cat_amm_trasp') : null;
    return $term instanceof WP_Term && isset($options[$id])
        && '1' !== (string) get_term_meta($id, 'obbligo_non_applicabile', true) ? $term : null;
}

function dci_at_bulk_move_can_edit($id) {
    $post = get_post($id);
    return $post && 'elemento_trasparenza' === $post->post_type
        && !in_array($post->post_status, array('trash', 'auto-draft'), true)
        && current_user_can('edit_post', $id) && !wp_check_post_lock($id);
}

function dci_at_bulk_move_term_path($id) {
    $term = get_term($id, 'tipi_cat_amm_trasp');
    if (!$term instanceof WP_Term) {
        return 'Sezione ID ' . $id;
    }
    $names = array($term->name);
    foreach (get_ancestors($id, 'tipi_cat_amm_trasp', 'taxonomy') as $parent_id) {
        $parent = get_term($parent_id, 'tipi_cat_amm_trasp');
        if ($parent instanceof WP_Term) {
            array_unshift($names, $parent->name);
        }
    }
    return implode(' › ', $names);
}

function dci_at_bulk_move_key($kind, $token) {
    return 'dci_at_move_' . $kind . '_' . get_current_user_id() . '_' . $token;
}

function dci_at_bulk_move_request_token() {
    $token = isset($_POST['token']) && is_string($_POST['token']) ? wp_unslash($_POST['token']) : '';
    if (!preg_match('/^[a-f0-9-]{36}$/D', $token)) {
        wp_send_json_error(array('message' => 'Operazione non valida.'), 400);
    }
    return $token;
}

add_action('wp_ajax_dci_at_move_preview', 'dci_at_bulk_move_preview');
function dci_at_bulk_move_preview() {
    dci_at_bulk_move_ajax_auth();
    $raw = isset($_POST['ids']) && is_string($_POST['ids']) ? wp_unslash($_POST['ids']) : '';
    if (!preg_match('/^[1-9][0-9]*(,[1-9][0-9]*){0,49}$/D', $raw)) {
        wp_send_json_error(array('message' => 'Seleziona da 1 a 50 elementi.'), 400);
    }
    $ids = array_values(array_unique(array_map('absint', explode(',', $raw))));
    $target_id = isset($_POST['target']) && is_scalar($_POST['target']) ? absint($_POST['target']) : 0;
    $target = dci_at_bulk_move_target($target_id);
    if (!$target) {
        wp_send_json_error(array('message' => 'La destinazione non è disponibile.'), 400);
    }
    _prime_post_caches($ids, false, true);
    $rows = array();
    $requires_year = dci_at_section_flag($target, DCI_AT_SECTION_REFERENCE_YEAR);
    foreach ($ids as $id) {
        $row = array('id' => $id, 'title' => 'Elemento ID ' . $id, 'before' => array(), 'origins' => array(), 'status' => 'skipped');
        if (dci_at_bulk_move_can_edit($id)) {
            $row['title'] = get_post_field('post_title', $id);
            $before = dci_at_bulk_move_term_ids($id);
            if (is_wp_error($before)) {
                wp_send_json_error(array('message' => 'Impossibile verificare le sezioni originali. Nessun dato modificato.'), 500);
            }
            $row['before'] = $before;
            $row['origins'] = array_map('dci_at_bulk_move_term_path', $before);
            $row['status'] = array($target_id) === $before ? 'unchanged' : (
                $requires_year && !dci_at_parse_year(get_post_meta($id, DCI_AT_POST_REFERENCE_YEAR, true)) ? 'missing_year' : 'ready'
            );
        }
        $rows[] = $row;
    }
    $token = wp_generate_uuid4();
    $plan = array('target' => $target_id, 'destination' => dci_at_bulk_move_term_path($target_id), 'rows' => $rows);
    if (!set_transient(dci_at_bulk_move_key('plan', $token), $plan, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error(array('message' => 'Impossibile salvare il riepilogo. Riprova.'), 500);
    }
    wp_send_json_success(array('token' => $token, 'destination' => $plan['destination'], 'rows' => $rows));
}

add_action('wp_ajax_dci_at_move_progress', 'dci_at_bulk_move_progress');
function dci_at_bulk_move_progress() {
    dci_at_bulk_move_ajax_auth();
    $token = dci_at_bulk_move_request_token();
    $progress = get_transient(dci_at_bulk_move_key('progress', $token));
    wp_send_json_success(is_array($progress) ? $progress : array('state' => 'waiting'));
}

add_action('wp_ajax_dci_at_move_execute', 'dci_at_bulk_move_execute');
function dci_at_bulk_move_execute() {
    dci_at_bulk_move_ajax_auth();
    $token = dci_at_bulk_move_request_token();
    if (!isset($_POST['confirm']) || '1' !== $_POST['confirm']) {
        wp_send_json_error(array('message' => 'Conferma esplicitamente lo spostamento.'), 400);
    }
    global $wpdb;
    $lock_token = wp_generate_uuid4();
    $locked = $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)",
        'dci_at_bulk_move_lock', $lock_token, 'no'
    ));
    if (1 !== $locked) {
        wp_send_json_error(array('message' => 'Uno spostamento è già in corso o richiede verifica tecnica.'), 409);
    }
    $plan_key = dci_at_bulk_move_key('plan', $token);
    $progress_key = dci_at_bulk_move_key('progress', $token);
    $was_deferred = wp_defer_term_counting();
    $error = '';
    $progress = null;
    try {
        // Il piano viene letto e consumato sotto lo stesso lock del motore.
        $plan = get_transient($plan_key);
        if (!is_array($plan) || empty($plan['rows']) || count($plan['rows']) > 50) {
            $error = 'Riepilogo scaduto o già utilizzato. Generane uno nuovo.';
        } elseif (!dci_at_bulk_move_target((int) $plan['target'])
            || dci_at_bulk_move_term_path((int) $plan['target']) !== $plan['destination']) {
            $error = 'La destinazione non è più disponibile o è stata rinominata. Genera un nuovo riepilogo.';
        } elseif (!delete_transient($plan_key)) {
            $error = 'Impossibile confermare il riepilogo. Nessuna modifica avviata.';
        } else {
            $target_id = (int) $plan['target'];
            $progress = array('state' => 'running', 'total' => count($plan['rows']), 'processed' => 0,
                'counts' => array('moved' => 0, 'unchanged' => 0, 'skipped' => 0, 'missing_year' => 0, 'changed' => 0, 'failed' => 0),
                'results' => array());
            $publish = static function () use (&$progress, $progress_key) {
                set_transient($progress_key, $progress, 15 * MINUTE_IN_SECONDS);
            };
            $publish();
            $started = microtime(true);
            $last_publish = $started;
            $stop = false;
            wp_defer_term_counting(true);
            foreach ($plan['rows'] as $row) {
                $id = (int) $row['id'];
                $result = 'skipped';
                if (!$stop && microtime(true) - $started <= 15 && dci_at_bulk_move_can_edit($id)) {
                    // Non ampliare mai l'insieme degli elementi confermati come idonei.
                    if ('ready' === $row['status']) {
                        $result = dci_at_bulk_move_one($id, $target_id, $row['before']);
                    } else {
                        $result = $row['status'];
                    }
                    if ('failed' === $result) {
                        $stop = true;
                    }
                }
                $progress['counts'][$result]++;
                $progress['processed']++;
                $progress['results'][] = array('id' => $id, 'status' => $result);
                // Limita le scritture di avanzamento a circa 2 aggiornamenti/s.
                if (microtime(true) - $last_publish >= 0.5) {
                    $publish();
                    $last_publish = microtime(true);
                }
            }
        }
    } catch (Throwable $exception) {
        $error = 'Operazione interrotta. Verifica le associazioni prima di riprovare.';
        if (is_array($progress)) {
            $progress['state'] = 'interrupted';
        }
    } finally {
        try {
            wp_defer_term_counting($was_deferred);
        } finally {
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
                'dci_at_bulk_move_lock', $lock_token
            ));
        }
    }
    if (is_array($progress)) {
        $progress['state'] = $error ? 'interrupted' : 'done';
        if ($error) {
            $progress['message'] = $error;
        }
        set_transient($progress_key, $progress, 15 * MINUTE_IN_SECONDS);
        wp_send_json_success($progress);
    }
    wp_send_json_error(array('message' => $error ?: 'Operazione non avviata.'), 409);
}

add_action('admin_notices', 'dci_at_bulk_move_notice');
function dci_at_bulk_move_notice() {
    $screen = get_current_screen();
    if (!$screen || 'edit-elemento_trasparenza' !== $screen->id || !dci_at_bulk_move_allowed()
        || empty($_GET['dci_at_move_status']) || !is_string($_GET['dci_at_move_status'])) {
        return;
    }
    $messages = array(
        'limit' => 'Seleziona da 1 a 50 elementi per operazione. Nessun elemento è stato spostato.',
        'confirm' => 'Apri la procedura guidata e conferma il riepilogo prima di applicare lo spostamento. Nessun elemento è stato spostato.',
        'target' => 'Seleziona una sezione interna disponibile per gli Elementi Trasparenza e con obbligo applicabile. Nessun elemento è stato spostato.',
        'busy' => 'Uno spostamento è già in corso oppure è stato interrotto. Nessuna nuova operazione avviata. Se il blocco persiste, richiedi una verifica tecnica.',
    );
    $status = sanitize_key($_GET['dci_at_move_status']);
    $message = $messages[$status] ?? '';
    if ('done' === $status) {
        $number = static function ($key) { return isset($_GET[$key]) && is_scalar($_GET[$key]) ? absint($_GET[$key]) : 0; };
        $message = sprintf('Spostamento concluso. Spostati: %d. Già nella destinazione: %d. Non elaborati (permessi, blocco di modifica, limite di tempo o interruzione): %d.', $number('dci_at_moved'), $number('dci_at_unchanged'), $number('dci_at_skipped'));
        if ($missing_year = $number('dci_at_missing_year')) {
            $message .= ' ' . sprintf(__('Elementi lasciati nella sezione originale perché manca l’anno di riferimento: %d.', 'design_comuni_italia'), $missing_year);
        }
        if (!empty($_GET['dci_at_failed']) && is_string($_GET['dci_at_failed'])) {
            $message .= ' Operazione interrotta per errore: verifica le associazioni dell’elemento ID ' . absint($_GET['dci_at_failed']) . '. La copia delle sezioni precedenti è conservata, se il salvataggio è riuscito.';
        }
    }
    if ($message !== '') {
        echo '<div class="notice notice-info is-dismissible"><p>' . esc_html($message) . '</p></div>';
    }
}
