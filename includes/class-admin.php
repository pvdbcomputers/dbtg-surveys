<?php
/**
 * Admin: post type, builder, settings, import/export, duplicate.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DBTG_Survey_Admin {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_cpt' ) );
		add_action( 'add_meta_boxes_' . DBTG_SURVEYS_CPT, array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . DBTG_SURVEYS_CPT, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'manage_' . DBTG_SURVEYS_CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . DBTG_SURVEYS_CPT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_dbtg_survey_duplicate', array( __CLASS__, 'duplicate' ) );
		add_action( 'admin_post_dbtg_survey_export_json', array( __CLASS__, 'export_json' ) );
		add_action( 'admin_post_dbtg_survey_import', array( __CLASS__, 'import' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ) );
		add_filter( 'use_block_editor_for_post_type', function ( $use, $type ) {
			return DBTG_SURVEYS_CPT === $type ? false : $use;
		}, 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	public static function register_cpt() {
		register_post_type(
			DBTG_SURVEYS_CPT,
			array(
				'labels'          => array(
					'name'               => 'Surveys',
					'singular_name'      => 'Survey',
					'add_new'            => 'Nieuwe survey',
					'add_new_item'       => 'Nieuwe survey',
					'edit_item'          => 'Survey bewerken',
					'view_item'          => 'Survey bekijken',
					'all_items'          => 'Alle surveys',
					'search_items'       => 'Surveys zoeken',
					'not_found'          => 'Geen surveys gevonden',
					'not_found_in_trash' => 'Geen surveys in prullenbak',
					'menu_name'          => 'Surveys',
				),
				'public'              => true,
				'exclude_from_search' => true,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false,
				'menu_icon'           => 'dashicons-feedback',
				'menu_position'       => 26,
				'supports'            => array( 'title' ),
				'rewrite'             => array( 'slug' => 'survey', 'with_front' => false ),
				'has_archive'         => false,
				'capability_type'     => 'post',
			)
		);
	}

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . DBTG_SURVEYS_CPT, 'Survey importeren', 'Importeren', 'edit_posts', 'dbtg-survey-import', array( __CLASS__, 'import_page' ) );
	}

	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || DBTG_SURVEYS_CPT !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'dbtg-survey-admin', DBTG_SURVEYS_URL . 'assets/admin.css', array(), DBTG_SURVEYS_VERSION );
		if ( 'post' === $screen->base ) {
			wp_enqueue_media();
			wp_enqueue_script( 'dbtg-survey-builder', DBTG_SURVEYS_URL . 'assets/admin-builder.js', array( 'jquery' ), DBTG_SURVEYS_VERSION, true );
			wp_localize_script( 'dbtg-survey-builder', 'DBTG_TYPES', DBTG_Survey_Schema::type_labels() );
		}
	}

	public static function meta_boxes( $post ) {
		add_meta_box( 'dbtg_builder', 'Survey-inhoud', array( __CLASS__, 'box_builder' ), DBTG_SURVEYS_CPT, 'normal', 'high' );
		add_meta_box( 'dbtg_publish', 'Delen', array( __CLASS__, 'box_share' ), DBTG_SURVEYS_CPT, 'side', 'high' );
		add_meta_box( 'dbtg_settings', 'Instellingen', array( __CLASS__, 'box_settings' ), DBTG_SURVEYS_CPT, 'side', 'default' );
	}

	public static function box_builder( $post ) {
		wp_nonce_field( 'dbtg_survey_save', 'dbtg_survey_nonce' );
		$schema = DBTG_Survey_Schema::get( $post->ID );
		if ( ! $schema['sections'] ) {
			$schema['sections'] = array(
				array(
					'title'     => '1. Algemeen',
					'questions' => array(
						array( 'id' => 'overall', 'type' => 'stars', 'label' => 'How satisfied were you overall?', 'name' => 'Overall satisfaction', 'required' => true ),
					),
				),
			);
			$schema = DBTG_Survey_Schema::sanitize( $schema );
		}
		$has_responses = DBTG_Survey_Responses::count( $post->ID ) > 0;
		?>
		<?php if ( $has_responses ) : ?>
			<div class="notice notice-warning inline"><p>Deze survey heeft al antwoorden. Vragen hernoemen kan veilig; de <strong>ID</strong> van een vraag of de tekst van matrix-rijen wijzigen koppelt bestaande antwoorden los van die vraag.</p></div>
		<?php endif; ?>
		<div id="dbtg-builder"></div>
		<p class="dbtg-adv-toggle"><a href="#" id="dbtg-toggle-json">Geavanceerd: JSON bewerken / plakken</a></p>
		<div id="dbtg-json-wrap" hidden>
			<p class="description">De volledige survey als JSON. Plak hier een JSON die Claude heeft gemaakt en klik op <em>Toepassen</em>.</p>
			<textarea id="dbtg-schema" name="dbtg_schema" rows="18" class="large-text code"><?php echo esc_textarea( wp_json_encode( $schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
			<p><button type="button" class="button" id="dbtg-apply-json">Toepassen</button> <span id="dbtg-json-msg"></span></p>
		</div>
		<?php
	}

	public static function box_share( $post ) {
		$count = DBTG_Survey_Responses::count( $post->ID );
		$res   = admin_url( 'edit.php?post_type=' . DBTG_SURVEYS_CPT . '&page=dbtg-survey-results&survey=' . $post->ID );
		?>
		<p><strong>Shortcode</strong> (in elke pagina):</p>
		<input type="text" readonly class="widefat code" onclick="this.select()" value="<?php echo esc_attr( '[dbtg_survey id="' . $post->ID . '"]' ); ?>">
		<?php if ( 'publish' === $post->post_status ) : ?>
			<p><strong>Directe link:</strong><br><a href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank"><?php echo esc_html( get_permalink( $post ) ); ?></a></p>
		<?php else : ?>
			<p class="description">Publiceer de survey om een directe link te krijgen.</p>
		<?php endif; ?>
		<p><a class="button button-primary" href="<?php echo esc_url( $res ); ?>">Antwoorden bekijken (<?php echo (int) $count; ?>)</a></p>
		<p><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dbtg_survey_export_json&survey=' . $post->ID ), 'dbtg_export_json_' . $post->ID ) ); ?>">Survey exporteren als JSON</a></p>
		<?php
	}

	public static function box_settings( $post ) {
		$layout = get_post_meta( $post->ID, '_dbtg_layout', true );
		?>
		<p><label><strong>Weergave directe link</strong><br>
			<select name="dbtg_layout" class="widefat">
				<option value="standalone" <?php selected( 'theme' !== $layout ); ?>>Losse pagina (zoals de originele survey)</option>
				<option value="theme" <?php selected( 'theme', $layout ); ?>>Binnen het website-thema</option>
			</select></label></p>
		<p><label><strong>Melding per nieuw antwoord naar</strong><br>
			<input type="text" name="dbtg_notify" class="widefat" placeholder="naam@voorbeeld.org, ..." value="<?php echo esc_attr( get_post_meta( $post->ID, '_dbtg_notify', true ) ); ?>"></label>
			<span class="description">Leeg laten = geen e-mail.</span></p>
		<p><label><input type="checkbox" name="dbtg_closed" value="1" <?php checked( (bool) get_post_meta( $post->ID, '_dbtg_closed', true ) ); ?>> <strong>Survey gesloten</strong> (geen nieuwe antwoorden)</label></p>
		<p><label>Tekst bij gesloten survey<br>
			<input type="text" name="dbtg_closed_message" class="widefat" placeholder="This survey is closed. Thank you for your interest." value="<?php echo esc_attr( get_post_meta( $post->ID, '_dbtg_closed_message', true ) ); ?>"></label></p>
		<?php
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['dbtg_survey_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dbtg_survey_nonce'] ) ), 'dbtg_survey_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( isset( $_POST['dbtg_schema'] ) ) {
			$json = json_decode( wp_unslash( $_POST['dbtg_schema'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitised by schema.
			if ( is_array( $json ) ) {
				DBTG_Survey_Schema::save( $post_id, $json );
			}
		}
		update_post_meta( $post_id, '_dbtg_layout', isset( $_POST['dbtg_layout'] ) && 'theme' === $_POST['dbtg_layout'] ? 'theme' : 'standalone' );
		$notify = isset( $_POST['dbtg_notify'] ) ? sanitize_text_field( wp_unslash( $_POST['dbtg_notify'] ) ) : '';
		$notify = implode( ', ', array_filter( array_map( 'trim', explode( ',', $notify ) ), 'is_email' ) );
		update_post_meta( $post_id, '_dbtg_notify', $notify );
		update_post_meta( $post_id, '_dbtg_closed', empty( $_POST['dbtg_closed'] ) ? '' : '1' );
		update_post_meta( $post_id, '_dbtg_closed_message', isset( $_POST['dbtg_closed_message'] ) ? sanitize_text_field( wp_unslash( $_POST['dbtg_closed_message'] ) ) : '' );
	}

	public static function columns( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['dbtg_responses'] = 'Antwoorden';
				$new['dbtg_shortcode'] = 'Shortcode';
				$new['dbtg_status']    = 'Status';
			}
		}
		return $new;
	}

	public static function column( $col, $post_id ) {
		if ( 'dbtg_responses' === $col ) {
			$url = admin_url( 'edit.php?post_type=' . DBTG_SURVEYS_CPT . '&page=dbtg-survey-results&survey=' . $post_id );
			printf( '<a href="%s"><strong>%d</strong> bekijken</a>', esc_url( $url ), (int) DBTG_Survey_Responses::count( $post_id ) );
		} elseif ( 'dbtg_shortcode' === $col ) {
			printf( '<code>[dbtg_survey id="%d"]</code>', (int) $post_id );
		} elseif ( 'dbtg_status' === $col ) {
			echo get_post_meta( $post_id, '_dbtg_closed', true ) ? 'Gesloten' : 'Open';
		}
	}

	public static function row_actions( $actions, $post ) {
		if ( DBTG_SURVEYS_CPT !== $post->post_type ) {
			return $actions;
		}
		$actions['dbtg_results']   = sprintf( '<a href="%s">Antwoorden</a>', esc_url( admin_url( 'edit.php?post_type=' . DBTG_SURVEYS_CPT . '&page=dbtg-survey-results&survey=' . $post->ID ) ) );
		$actions['dbtg_duplicate'] = sprintf( '<a href="%s">Dupliceren</a>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dbtg_survey_duplicate&survey=' . $post->ID ), 'dbtg_duplicate_' . $post->ID ) ) );
		return $actions;
	}

	public static function duplicate() {
		$id = isset( $_GET['survey'] ) ? (int) $_GET['survey'] : 0;
		check_admin_referer( 'dbtg_duplicate_' . $id );
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_die( 'Geen toegang.' );
		}
		$src = get_post( $id );
		if ( ! $src || DBTG_SURVEYS_CPT !== $src->post_type ) {
			wp_die( 'Survey niet gevonden.' );
		}
		$new = wp_insert_post(
			array(
				'post_type'   => DBTG_SURVEYS_CPT,
				'post_status' => 'draft',
				'post_title'  => $src->post_title . ' (kopie)',
			)
		);
		foreach ( array( '_dbtg_schema', '_dbtg_layout', '_dbtg_notify', '_dbtg_closed_message' ) as $key ) {
			$v = get_post_meta( $id, $key, true );
			if ( '' !== $v ) {
				update_post_meta( $new, $key, wp_slash( $v ) );
			}
		}
		wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $new ) );
		exit;
	}

	public static function export_json() {
		$id = isset( $_GET['survey'] ) ? (int) $_GET['survey'] : 0;
		check_admin_referer( 'dbtg_export_json_' . $id );
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_die( 'Geen toegang.' );
		}
		$schema          = DBTG_Survey_Schema::get( $id );
		$schema          = array( 'title' => get_the_title( $id ) ) + $schema;
		$file            = sanitize_file_name( get_post_field( 'post_name', $id ) ?: 'survey-' . $id ) . '.json';
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $file . '"' );
		echo wp_json_encode( $schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore
		exit;
	}

	public static function import_page() {
		?>
		<div class="wrap">
			<h1>Survey importeren</h1>
			<p>Upload een survey-bestand (<code>.json</code>) of plak de JSON hieronder. Er wordt een nieuwe survey als <strong>concept</strong> aangemaakt die je daarna kunt controleren en publiceren.</p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="dbtg_survey_import">
				<?php wp_nonce_field( 'dbtg_survey_import' ); ?>
				<table class="form-table">
					<tr><th>Bestand</th><td><input type="file" name="dbtg_file" accept=".json,application/json"></td></tr>
					<tr><th>Of plak JSON</th><td><textarea name="dbtg_json" rows="14" class="large-text code" placeholder='{"title": "...", "sections": [...]}'></textarea></td></tr>
				</table>
				<?php submit_button( 'Importeren' ); ?>
			</form>
		</div>
		<?php
	}

	public static function import() {
		check_admin_referer( 'dbtg_survey_import' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$raw = '';
		if ( ! empty( $_FILES['dbtg_file']['tmp_name'] ) && is_uploaded_file( $_FILES['dbtg_file']['tmp_name'] ) ) { // phpcs:ignore
			$raw = file_get_contents( $_FILES['dbtg_file']['tmp_name'] ); // phpcs:ignore
		} elseif ( ! empty( $_POST['dbtg_json'] ) ) {
			$raw = wp_unslash( $_POST['dbtg_json'] ); // phpcs:ignore
		}
		$raw  = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $raw );
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			wp_safe_redirect( admin_url( 'edit.php?post_type=' . DBTG_SURVEYS_CPT . '&page=dbtg-survey-import&dbtg_msg=invalid' ) );
			exit;
		}
		$title = isset( $data['title'] ) ? sanitize_text_field( $data['title'] ) : 'Geïmporteerde survey';
		$id    = wp_insert_post(
			array(
				'post_type'   => DBTG_SURVEYS_CPT,
				'post_status' => 'draft',
				'post_title'  => $title,
			)
		);
		if ( ! $id || is_wp_error( $id ) ) {
			wp_die( 'Aanmaken mislukt.' );
		}
		// Embedded logo (data URI) -> media library.
		if ( isset( $data['header']['logo'] ) && is_string( $data['header']['logo'] ) && 0 === strpos( $data['header']['logo'], 'data:image/' ) ) {
			$data['header']['logo'] = self::sideload_data_uri( $data['header']['logo'], $id, $title );
		}
		DBTG_Survey_Schema::save( $id, $data );
		if ( ! empty( $data['settings'] ) && is_array( $data['settings'] ) ) {
			$st = $data['settings'];
			if ( ! empty( $st['notify'] ) ) {
				update_post_meta( $id, '_dbtg_notify', implode( ', ', array_filter( array_map( 'trim', explode( ',', sanitize_text_field( $st['notify'] ) ) ), 'is_email' ) ) );
			}
			if ( ! empty( $st['layout'] ) ) {
				update_post_meta( $id, '_dbtg_layout', 'theme' === $st['layout'] ? 'theme' : 'standalone' );
			}
		}
		wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $id . '&dbtg_msg=imported' ) );
		exit;
	}

	private static function sideload_data_uri( $uri, $post_id, $title ) {
		if ( ! preg_match( '#^data:image/(png|jpe?g|gif|webp);base64,(.+)$#s', $uri, $m ) ) {
			return '';
		}
		$bin = base64_decode( $m[2], true ); // phpcs:ignore
		if ( false === $bin || strlen( $bin ) > 5 * MB_IN_BYTES ) {
			return '';
		}
		$ext    = 'jpeg' === $m[1] ? 'jpg' : $m[1];
		$upload = wp_upload_bits( sanitize_file_name( 'survey-logo-' . $post_id . '.' . $ext ), null, $bin );
		if ( ! empty( $upload['error'] ) ) {
			return '';
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$att = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/' . ( 'jpg' === $ext ? 'jpeg' : $ext ),
				'post_title'     => 'Logo – ' . $title,
				'post_status'    => 'inherit',
			),
			$upload['file'],
			$post_id
		);
		if ( $att && ! is_wp_error( $att ) ) {
			wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $upload['file'] ) );
		}
		return $upload['url'];
	}

	public static function notices() {
		if ( empty( $_GET['dbtg_msg'] ) ) { // phpcs:ignore
			return;
		}
		$m = sanitize_key( $_GET['dbtg_msg'] ); // phpcs:ignore
		if ( 'imported' === $m ) {
			echo '<div class="notice notice-success is-dismissible"><p>Survey geïmporteerd als concept. Controleer de inhoud en klik op <strong>Publiceren</strong>.</p></div>';
		} elseif ( 'invalid' === $m ) {
			echo '<div class="notice notice-error"><p>Ongeldige JSON. Controleer het bestand.</p></div>';
		}
	}

	public static function on_delete( $post_id ) {
		if ( DBTG_SURVEYS_CPT === get_post_type( $post_id ) ) {
			DBTG_Survey_Responses::delete_for_survey( $post_id );
		}
	}
}
