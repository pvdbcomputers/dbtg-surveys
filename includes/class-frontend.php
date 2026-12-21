<?php
/**
 * Front-end: shortcode, standalone page, submission handling.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DBTG_Survey_Frontend {

	public static function init() {
		add_shortcode( 'dbtg_survey', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'rest_routes' ) );
		add_action( 'admin_post_dbtg_survey_submit', array( __CLASS__, 'handle_post' ) );
		add_action( 'admin_post_nopriv_dbtg_survey_submit', array( __CLASS__, 'handle_post' ) );
		add_filter( 'template_include', array( __CLASS__, 'template' ) );
		add_filter( 'the_content', array( __CLASS__, 'content' ) );
	}

	public static function register_assets() {
		wp_register_style( 'dbtg-survey', DBTG_SURVEYS_URL . 'assets/survey.css', array(), DBTG_SURVEYS_VERSION );
		wp_register_script( 'dbtg-survey', DBTG_SURVEYS_URL . 'assets/survey.js', array(), DBTG_SURVEYS_VERSION, true );
	}

	public static function enqueue() {
		if ( ! wp_style_is( 'dbtg-survey', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'dbtg-survey' );
		wp_enqueue_script( 'dbtg-survey' );
	}

	/**
	 * [dbtg_survey id="123"] or [dbtg_survey slug="marseille-2026"]
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0, 'slug' => '' ), $atts, 'dbtg_survey' );
		$post = null;
		if ( $atts['id'] ) {
			$post = get_post( (int) $atts['id'] );
		} elseif ( $atts['slug'] ) {
			$post = get_page_by_path( sanitize_title( $atts['slug'] ), OBJECT, DBTG_SURVEYS_CPT );
		}
		if ( ! $post || DBTG_SURVEYS_CPT !== $post->post_type ) {
			return current_user_can( 'edit_posts' ) ? '<p><em>DBTG Surveys: survey niet gevonden.</em></p>' : '';
		}
		if ( 'publish' !== $post->post_status && ! current_user_can( 'edit_post', $post->ID ) ) {
			return '';
		}
		return self::render( $post->ID, false );
	}

	public static function is_standalone( $post_id ) {
		return 'theme' !== get_post_meta( $post_id, '_dbtg_layout', true );
	}

	public static function template( $template ) {
		if ( is_singular( DBTG_SURVEYS_CPT ) && self::is_standalone( get_queried_object_id() ) ) {
			return DBTG_SURVEYS_DIR . 'templates/standalone.php';
		}
		return $template;
	}

	public static function content( $content ) {
		if ( is_singular( DBTG_SURVEYS_CPT ) && in_the_loop() && is_main_query() ) {
			return self::render( get_the_ID(), false );
		}
		return $content;
	}

	public static function is_closed( $post_id ) {
		return (bool) get_post_meta( $post_id, '_dbtg_closed', true );
	}

	/**
	 * Render the full survey.
	 */
	public static function render( $post_id, $standalone ) {
		self::enqueue();
		$s      = DBTG_Survey_Schema::get( $post_id );
		$done   = isset( $_GET['dbtg_done'] ) && (int) $_GET['dbtg_done'] === (int) $post_id; // phpcs:ignore WordPress.Security.NonceVerification
		$errors = array();
		if ( isset( $_GET['dbtg_err'] ) && (int) $_GET['dbtg_err'] === (int) $post_id ) { // phpcs:ignore WordPress.Security.NonceVerification
			$errors = get_transient( 'dbtg_err_' . md5( self::client_key() ) );
			$errors = is_array( $errors ) ? $errors : array();
		}

		$style = sprintf( '--dbtg-blue:%s;--dbtg-navy:%s;', esc_attr( $s['theme']['primary'] ), esc_attr( $s['theme']['dark'] ) );

		ob_start();
		?>
		<div class="dbtg-survey<?php echo $standalone ? ' dbtg-standalone' : ''; ?>" style="<?php echo $style; // phpcs:ignore ?>" data-survey="<?php echo (int) $post_id; ?>">
			<?php if ( $s['header']['logo'] || $s['header']['bars'] ) : ?>
			<header class="dbtg-head"><div class="dbtg-wrap">
				<?php if ( $s['header']['logo'] ) : ?>
					<img class="dbtg-logo" src="<?php echo esc_url( $s['header']['logo'] ); ?>" alt="<?php echo esc_attr( get_the_title( $post_id ) ); ?>">
				<?php endif; ?>
				<?php if ( $s['header']['bars'] ) : ?>
				<div class="dbtg-banner">
					<?php foreach ( $s['header']['bars'] as $bar ) : ?>
						<span class="dbtg-bar"><?php echo esc_html( $bar ); ?></span>
					<?php endforeach; ?>
				</div>
				<?php endif; ?>
			</div></header>
			<?php endif; ?>

			<div class="dbtg-wrap">
			<?php if ( $done ) : ?>
				<div class="dbtg-thanks"><?php echo wp_kses_post( $s['thank_you'] ); ?></div>
			<?php elseif ( self::is_closed( $post_id ) ) : ?>
				<div class="dbtg-thanks"><p><?php echo esc_html( get_post_meta( $post_id, '_dbtg_closed_message', true ) ?: 'This survey is closed. Thank you for your interest.' ); ?></p></div>
			<?php else : ?>
				<?php if ( $s['intro'] ) : ?>
					<div class="dbtg-intro"><?php echo wp_kses_post( wpautop( $s['intro'] ) ); ?></div>
				<?php endif; ?>

				<form class="dbtg-form" method="post" novalidate
					action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
					data-rest="<?php echo esc_url( rest_url( 'dbtg-surveys/v1/surveys/' . (int) $post_id . '/responses' ) ); ?>">
					<input type="hidden" name="action" value="dbtg_survey_submit">
					<input type="hidden" name="survey_id" value="<?php echo (int) $post_id; ?>">
					<input type="hidden" name="return" value="<?php echo esc_url( self::current_url() ); ?>">
					<input type="hidden" name="t" value="<?php echo esc_attr( time() ); ?>">
					<div class="dbtg-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

					<?php foreach ( $s['sections'] as $sec ) : ?>
					<section class="dbtg-section">
						<?php if ( $sec['title'] ) : ?><h2><?php echo esc_html( $sec['title'] ); ?></h2><?php endif; ?>
						<?php
						foreach ( $sec['questions'] as $q ) {
							echo self::render_question( $q, isset( $errors[ $q['id'] ] ) ? $errors[ $q['id'] ] : '' ); // phpcs:ignore
						}
						?>
					</section>
					<?php endforeach; ?>

					<div class="dbtg-actions">
						<p class="dbtg-formerr" role="alert" hidden>Please check the highlighted questions.</p>
						<button class="dbtg-btn" type="submit"><?php echo esc_html( $s['submit_label'] ); ?></button>
					</div>
				</form>
				<div class="dbtg-thanks dbtg-thanks-js" hidden><?php echo wp_kses_post( $s['thank_you'] ); ?></div>
			<?php endif; ?>
			</div>

			<?php if ( $s['footer'] ) : ?>
				<footer class="dbtg-foot"><?php echo esc_html( $s['footer'] ); ?></footer>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function render_question( array $q, $error ) {
		$id   = $q['id'];
		$name = 'a[' . $id . ']';
		$uid  = 'dbtg-' . $id;
		$req  = $q['required'] ? ' <span class="dbtg-req" aria-hidden="true">*</span>' : '';
		$hint = $q['hint'] ? '<span class="dbtg-hint">' . esc_html( $q['hint'] ) . '</span>' : '';
		$lbl  = wp_kses( $q['label'], array( 'strong' => array(), 'em' => array(), 'br' => array(), 'a' => array( 'href' => array(), 'target' => array() ) ) );

		ob_start();
		if ( 'info' === $q['type'] ) {
			echo '<div class="dbtg-q dbtg-info"><p>' . $lbl . '</p>' . $hint . '</div>'; // phpcs:ignore
			return ob_get_clean();
		}
		printf(
			'<div class="dbtg-q%s" data-type="%s" data-id="%s"%s>',
			$error ? ' dbtg-invalid' : '',
			esc_attr( $q['type'] ),
			esc_attr( $id ),
			$q['required'] ? ' data-required="1"' : ''
		);

		switch ( $q['type'] ) {
			case 'text':
				printf( '<label class="dbtg-t" for="%1$s">%2$s%3$s%4$s</label>', esc_attr( $uid ), $lbl, $req, $hint ); // phpcs:ignore
				printf( '<textarea id="%s" name="%s" placeholder="%s"></textarea>', esc_attr( $uid ), esc_attr( $name ), esc_attr( $q['placeholder'] ) );
				break;
			case 'short':
			case 'email':
				printf( '<label class="dbtg-t" for="%1$s">%2$s%3$s%4$s</label>', esc_attr( $uid ), $lbl, $req, $hint ); // phpcs:ignore
				printf(
					'<input id="%s" type="%s" name="%s" placeholder="%s"%s>',
					esc_attr( $uid ),
					'email' === $q['type'] ? 'email' : 'text',
					esc_attr( $name ),
					esc_attr( $q['placeholder'] ),
					'email' === $q['type'] ? ' autocomplete="email"' : ''
				);
				break;
			case 'stars':
				$labels = array( 1 => 'Poor', 2 => 'Fair', 3 => 'Good', 4 => 'Very good', 5 => 'Excellent' );
				echo '<fieldset><legend class="dbtg-t">' . $lbl . $req . $hint . '</legend><div class="dbtg-stars">'; // phpcs:ignore
				for ( $i = $q['scale']; $i >= 1; $i-- ) {
					$aria = $i . ' of ' . $q['scale'] . ( 5 === $q['scale'] ? ' – ' . $labels[ $i ] : '' );
					printf(
						'<input type="radio" id="%1$s-%2$d" name="%3$s" value="%2$d"><label for="%1$s-%2$d" title="%4$s"><span class="dbtg-sr">%4$s</span>★</label>',
						esc_attr( $uid ),
						(int) $i,
						esc_attr( $name ),
						esc_attr( $aria )
					);
				}
				echo '<span class="dbtg-starlabel" aria-hidden="true"></span></div></fieldset>';
				break;
			case 'choice':
				echo '<fieldset><legend class="dbtg-t">' . $lbl . $req . $hint . '</legend><div class="dbtg-choice">'; // phpcs:ignore
				foreach ( $q['options'] as $opt ) {
					printf(
						'<label><input type="%s" name="%s" value="%s"> <span>%s</span></label>',
						$q['multiple'] ? 'checkbox' : 'radio',
						esc_attr( $q['multiple'] ? $name . '[]' : $name ),
						esc_attr( $opt ),
						esc_html( $opt )
					);
				}
				echo '</div>';
				if ( $q['comment'] ) {
					printf(
						'<div class="dbtg-comment"><label class="dbtg-sub" for="%1$s-c">%2$s</label><textarea id="%1$s-c" name="a[%3$s__comment]"></textarea></div>',
						esc_attr( $uid ),
						esc_html( $q['comment_label'] ),
						esc_attr( $id )
					);
				}
				echo '</fieldset>';
				break;
			case 'grid':
				echo '<fieldset><legend class="dbtg-t">' . $lbl . $req . $hint . '</legend><div class="dbtg-grid"><table><thead><tr><th>' . esc_html( $q['row_header'] ) . '</th>'; // phpcs:ignore
				foreach ( $q['columns'] as $c ) {
					echo '<th scope="col">' . esc_html( $c ) . '</th>';
				}
				echo '</tr></thead><tbody>';
				foreach ( $q['rows'] as $ri => $row ) {
					echo '<tr><th scope="row">' . esc_html( $row['label'] );
					if ( $row['sub'] ) {
						echo '<small>' . esc_html( $row['sub'] ) . '</small>';
					}
					echo '</th>';
					foreach ( $q['columns'] as $c ) {
						printf(
							'<td><input type="radio" name="%s[%d]" value="%s" aria-label="%s"></td>',
							esc_attr( $name ),
							(int) $ri,
							esc_attr( $c ),
							esc_attr( $row['label'] . ': ' . $c )
						);
					}
					echo '</tr>';
				}
				echo '</tbody></table></div></fieldset>';
				break;
		}
		printf( '<div class="dbtg-err"%s>%s</div>', $error ? '' : ' hidden', esc_html( $error ? $error : 'This question is required.' ) );
		echo '</div>';
		return ob_get_clean();
	}

	private static function current_url() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore
		$url = home_url( $uri );
		return remove_query_arg( array( 'dbtg_done', 'dbtg_err' ), $url );
	}

	private static function client_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return $ip . '|' . $ua;
	}

	/**
	 * Core submission logic shared by REST and admin-post.
	 *
	 * @return array{ok:bool, code:string, errors?:array, id?:int}
	 */
	public static function process( $survey_id, array $data ) {
		$post = get_post( $survey_id );
		if ( ! $post || DBTG_SURVEYS_CPT !== $post->post_type || 'publish' !== $post->post_status ) {
			return array( 'ok' => false, 'code' => 'not_found' );
		}
		if ( self::is_closed( $survey_id ) ) {
			return array( 'ok' => false, 'code' => 'closed' );
		}
		// Honeypot and too-fast submissions: pretend success, store nothing.
		$t = isset( $data['t'] ) ? (int) $data['t'] : 0;
		if ( ! empty( $data['website'] ) || ( $t && time() - $t < 3 ) ) {
			return array( 'ok' => true, 'code' => 'ok' );
		}
		if ( DBTG_Survey_Responses::recent_from_ip( $survey_id, 10 ) >= (int) apply_filters( 'dbtg_surveys_max_per_ip', 10 ) ) {
			return array( 'ok' => false, 'code' => 'rate_limited' );
		}

		$schema = DBTG_Survey_Schema::get( $survey_id );
		$res    = DBTG_Survey_Schema::collect( $schema, isset( $data['a'] ) ? $data['a'] : array() );
		if ( $res['errors'] ) {
			return array( 'ok' => false, 'code' => 'invalid', 'errors' => $res['errors'] );
		}
		if ( ! $res['answers'] ) {
			return array( 'ok' => false, 'code' => 'empty' );
		}
		$respondent = DBTG_Survey_Schema::respondent( $schema, $res['answers'] );
		$id         = DBTG_Survey_Responses::insert( $survey_id, $res['answers'], $respondent );
		if ( ! $id ) {
			return array( 'ok' => false, 'code' => 'db_error' );
		}
		self::notify( $survey_id, $schema, $res['answers'] );
		do_action( 'dbtg_survey_response_saved', $id, $survey_id, $res['answers'] );
		return array( 'ok' => true, 'code' => 'ok', 'id' => $id );
	}

	private static function notify( $survey_id, array $schema, array $answers ) {
		$to = trim( (string) get_post_meta( $survey_id, '_dbtg_notify', true ) );
		if ( '' === $to ) {
			return;
		}
		$list = array_filter( array_map( 'trim', explode( ',', $to ) ), 'is_email' );
		if ( ! $list ) {
			return;
		}
		$title = get_the_title( $survey_id );
		$body  = 'New response to "' . $title . "\"\n\n" . DBTG_Survey_Schema::response_text( $schema, $answers );
		$body .= "\n\n---\nAll responses: " . admin_url( 'edit.php?post_type=' . DBTG_SURVEYS_CPT . '&page=dbtg-survey-results&survey=' . (int) $survey_id );
		wp_mail( $list, 'New survey response: ' . $title, $body );
	}

	public static function rest_routes() {
		register_rest_route(
			'dbtg-surveys/v1',
			'/surveys/(?P<id>\d+)/responses',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_REST_Request $req ) {
					$data = $req->get_body_params();
					if ( ! $data ) {
						$data = (array) $req->get_json_params();
					}
					// REST body params are not slashed; collect() unslashes, so slash first.
					$res    = self::process( (int) $req['id'], wp_slash( $data ) );
					$status = $res['ok'] ? 200 : ( 'invalid' === $res['code'] || 'empty' === $res['code'] ? 422 : ( 'rate_limited' === $res['code'] ? 429 : ( 'closed' === $res['code'] ? 403 : 400 ) ) );
					unset( $res['id'] );
					return new WP_REST_Response( $res, $status );
				},
			)
		);
	}

	/**
	 * No-JS fallback via admin-post.php.
	 */
	public static function handle_post() {
		$survey_id = isset( $_POST['survey_id'] ) ? (int) $_POST['survey_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$return    = isset( $_POST['return'] ) ? esc_url_raw( wp_unslash( $_POST['return'] ) ) : home_url( '/' ); // phpcs:ignore
		$return    = wp_validate_redirect( $return, home_url( '/' ) );
		$res       = self::process( $survey_id, $_POST ); // phpcs:ignore
		if ( $res['ok'] ) {
			wp_safe_redirect( add_query_arg( 'dbtg_done', $survey_id, $return ) );
		} else {
			if ( ! empty( $res['errors'] ) ) {
				set_transient( 'dbtg_err_' . md5( self::client_key() ), $res['errors'], 300 );
			}
			wp_safe_redirect( add_query_arg( 'dbtg_err', $survey_id, $return ) );
		}
		exit;
	}
}
