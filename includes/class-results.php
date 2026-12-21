<?php
/**
 * Admin results page: summary per question, individual responses, CSV export.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DBTG_Survey_Results {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_dbtg_survey_csv', array( __CLASS__, 'csv' ) );
		add_action( 'admin_post_dbtg_survey_delete_response', array( __CLASS__, 'delete_response' ) );
	}

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . DBTG_SURVEYS_CPT, 'Antwoorden', 'Antwoorden', dbtg_surveys_results_cap(), 'dbtg-survey-results', array( __CLASS__, 'page' ) );
	}

	private static function url( $survey_id, $args = array() ) {
		return add_query_arg( array_merge( array( 'post_type' => DBTG_SURVEYS_CPT, 'page' => 'dbtg-survey-results', 'survey' => (int) $survey_id ), $args ), admin_url( 'edit.php' ) );
	}

	public static function page() {
		if ( ! current_user_can( dbtg_surveys_results_cap() ) ) {
			wp_die( 'Geen toegang.' );
		}
		$survey_id = isset( $_GET['survey'] ) ? (int) $_GET['survey'] : 0; // phpcs:ignore
		$post      = $survey_id ? get_post( $survey_id ) : null;

		echo '<div class="wrap">';
		if ( ! $post || DBTG_SURVEYS_CPT !== $post->post_type ) {
			self::overview();
			echo '</div>';
			return;
		}

		$schema = DBTG_Survey_Schema::get( $survey_id );
		$rows   = DBTG_Survey_Responses::all( $survey_id );
		$tab    = isset( $_GET['tab'] ) && 'responses' === $_GET['tab'] ? 'responses' : 'summary'; // phpcs:ignore
		$csv    = wp_nonce_url( admin_url( 'admin-post.php?action=dbtg_survey_csv&survey=' . $survey_id ), 'dbtg_csv_' . $survey_id );

		printf( '<h1 class="wp-heading-inline">Antwoorden: %s</h1>', esc_html( get_the_title( $post ) ) );
		printf( ' <a class="page-title-action" href="%s">Exporteren naar CSV (Excel)</a>', esc_url( $csv ) );
		printf( ' <a class="page-title-action" href="%s">Survey bewerken</a>', esc_url( get_edit_post_link( $survey_id ) ) );
		echo '<hr class="wp-header-end">';

		if ( ! empty( $_GET['deleted'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success is-dismissible"><p>Antwoord verwijderd.</p></div>';
		}

		$last = $rows ? mysql2date( 'j M Y, H:i', $rows[0]['created_at'] ) : '–';
		echo '<div class="dbtg-res-head">';
		printf( '<div class="dbtg-stat">Antwoorden<b>%d</b></div>', count( $rows ) );
		printf( '<div class="dbtg-stat">Laatste antwoord<b>%s</b></div>', esc_html( $last ) );
		printf( '<div class="dbtg-stat">Status<b>%s</b></div>', get_post_meta( $survey_id, '_dbtg_closed', true ) ? 'Gesloten' : ( 'publish' === $post->post_status ? 'Open' : 'Concept' ) );
		echo '</div>';

		echo '<nav class="nav-tab-wrapper">';
		printf( '<a class="nav-tab%s" href="%s">Samenvatting</a>', 'summary' === $tab ? ' nav-tab-active' : '', esc_url( self::url( $survey_id ) ) );
		printf( '<a class="nav-tab%s" href="%s">Alle antwoorden (%d)</a>', 'responses' === $tab ? ' nav-tab-active' : '', esc_url( self::url( $survey_id, array( 'tab' => 'responses' ) ) ), count( $rows ) );
		echo '</nav>';

		if ( ! $rows ) {
			echo '<p style="margin-top:20px">Nog geen antwoorden.</p></div>';
			return;
		}
		if ( 'responses' === $tab ) {
			self::responses( $survey_id, $schema, $rows );
		} else {
			self::summary( $schema, $rows );
		}
		echo '</div>';
	}

	private static function overview() {
		echo '<h1>Antwoorden per survey</h1>';
		$surveys = get_posts( array( 'post_type' => DBTG_SURVEYS_CPT, 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => -1, 'orderby' => 'date', 'order' => 'DESC' ) );
		if ( ! $surveys ) {
			echo '<p>Nog geen surveys.</p>';
			return;
		}
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Survey</th><th>Antwoorden</th><th>Status</th><th></th></tr></thead><tbody>';
		foreach ( $surveys as $s ) {
			printf(
				'<tr><td><strong>%s</strong></td><td>%d</td><td>%s</td><td><a class="button" href="%s">Bekijken</a></td></tr>',
				esc_html( $s->post_title ),
				(int) DBTG_Survey_Responses::count( $s->ID ),
				esc_html( get_post_meta( $s->ID, '_dbtg_closed', true ) ? 'Gesloten' : ( 'publish' === $s->post_status ? 'Open' : 'Concept' ) ),
				esc_url( self::url( $s->ID ) )
			);
		}
		echo '</tbody></table>';
	}

	private static function bar( $label, $n, $total, $sub = '' ) {
		$pct = $total ? round( 100 * $n / $total ) : 0;
		printf(
			'<div class="dbtg-barrow"><span>%s%s</span><div class="dbtg-bar"><span style="width:%d%%"></span></div><span class="dbtg-num">%d (%d%%)</span></div>',
			esc_html( $label ),
			$sub ? ' <small>' . esc_html( $sub ) . '</small>' : '',
			(int) $pct,
			(int) $n,
			(int) $pct
		);
	}

	private static function summary( array $schema, array $rows ) {
		$total = count( $rows );
		foreach ( $schema['sections'] as $sec ) {
			$qs = array_filter( $sec['questions'], function ( $q ) { return 'info' !== $q['type']; } );
			if ( ! $qs ) {
				continue;
			}
			if ( $sec['title'] ) {
				echo '<h2 class="dbtg-res-sec">' . esc_html( $sec['title'] ) . '</h2>';
			}
			foreach ( $qs as $q ) {
				$id       = $q['id'];
				$answered = 0;
				foreach ( $rows as $r ) {
					if ( isset( $r['answers'][ $id ] ) ) {
						$answered++;
					}
				}
				echo '<div class="dbtg-res-q">';
				echo '<h3>' . esc_html( wp_strip_all_tags( $q['label'] ) ) . '</h3>';
				printf( '<div class="dbtg-meta">%d van %d invullers beantwoordden deze vraag</div>', (int) $answered, (int) $total );

				switch ( $q['type'] ) {
					case 'stars':
						$dist = array_fill( 1, $q['scale'], 0 );
						$sum  = 0;
						foreach ( $rows as $r ) {
							$v = isset( $r['answers'][ $id ] ) ? (int) $r['answers'][ $id ] : 0;
							if ( $v >= 1 && $v <= $q['scale'] ) {
								$dist[ $v ]++;
								$sum += $v;
							}
						}
						if ( $answered ) {
							printf( '<p><span class="dbtg-avg">%s / %d</span> gemiddeld</p>', esc_html( number_format_i18n( $sum / $answered, 1 ) ), (int) $q['scale'] );
						}
						for ( $i = $q['scale']; $i >= 1; $i-- ) {
							self::bar( str_repeat( '★', $i ), $dist[ $i ], $answered );
						}
						break;

					case 'choice':
						$counts   = array_fill_keys( $q['options'], 0 );
						$comments = array();
						foreach ( $rows as $r ) {
							$v = isset( $r['answers'][ $id ] ) ? $r['answers'][ $id ] : null;
							foreach ( (array) $v as $opt ) {
								if ( isset( $counts[ $opt ] ) ) {
									$counts[ $opt ]++;
								}
							}
							if ( ! empty( $r['answers'][ $id . '__comment' ] ) ) {
								$comments[] = array( $r, ( $v ? implode( ', ', (array) $v ) . ': ' : '' ) . $r['answers'][ $id . '__comment' ] );
							}
						}
						foreach ( $counts as $opt => $n ) {
							self::bar( $opt, $n, $answered );
						}
						if ( $comments ) {
							echo '<p style="margin:12px 0 4px"><strong>Toelichtingen</strong></p>';
							self::text_list( $comments );
						}
						break;

					case 'grid':
						$numeric = array_values( array_filter( $q['columns'], 'is_numeric' ) );
						echo '<table class="dbtg-gridres"><thead><tr><th></th>';
						foreach ( $q['columns'] as $c ) {
							echo '<th>' . esc_html( $c ) . '</th>';
						}
						echo $numeric ? '<th>Gemiddeld</th><th>n</th>' : '';
						echo '</tr></thead><tbody>';
						foreach ( $q['rows'] as $row ) {
							$cnt = array_fill_keys( $q['columns'], 0 );
							$sum = 0;
							$n   = 0;
							foreach ( $rows as $r ) {
								$v = isset( $r['answers'][ $id ][ $row['label'] ] ) ? $r['answers'][ $id ][ $row['label'] ] : null;
								if ( null !== $v && isset( $cnt[ $v ] ) ) {
									$cnt[ $v ]++;
									if ( is_numeric( $v ) ) {
										$sum += (float) $v;
										$n++;
									}
								}
							}
							echo '<tr><td>' . esc_html( $row['label'] ) . ( $row['sub'] ? '<small>' . esc_html( $row['sub'] ) . '</small>' : '' ) . '</td>';
							foreach ( $q['columns'] as $c ) {
								echo '<td>' . ( $cnt[ $c ] ? (int) $cnt[ $c ] : '<span style="color:#c3c4c7">0</span>' ) . '</td>';
							}
							if ( $numeric ) {
								printf( '<td class="dbtg-avgcell">%s</td><td>%d</td>', $n ? esc_html( number_format_i18n( $sum / $n, 1 ) ) : '–', (int) $n );
							}
							echo '</tr>';
						}
						echo '</tbody></table>';
						break;

					default: // text, short, email
						$items = array();
						foreach ( $rows as $r ) {
							if ( isset( $r['answers'][ $id ] ) && '' !== (string) $r['answers'][ $id ] ) {
								$items[] = array( $r, (string) $r['answers'][ $id ] );
							}
						}
						if ( $items ) {
							self::text_list( $items );
						}
				}
				echo '</div>';
			}
		}
	}

	private static function text_list( array $items ) {
		echo '<ul class="dbtg-texts">';
		foreach ( $items as $it ) {
			list( $r, $txt ) = $it;
			printf(
				'<li>%s<small>%s%s</small></li>',
				esc_html( $txt ),
				esc_html( mysql2date( 'j M Y, H:i', $r['created_at'] ) ),
				$r['respondent'] ? ' · ' . esc_html( $r['respondent'] ) : ''
			);
		}
		echo '</ul>';
	}

	private static function responses( $survey_id, array $schema, array $rows ) {
		echo '<table class="widefat striped dbtg-resp-table" style="margin-top:16px;max-width:1100px"><thead><tr><th style="width:150px">Datum</th><th style="width:220px">Invuller</th><th>Antwoorden</th><th style="width:90px"></th></tr></thead><tbody>';
		$nr = count( $rows );
		foreach ( $rows as $r ) {
			$del = wp_nonce_url( admin_url( 'admin-post.php?action=dbtg_survey_delete_response&survey=' . $survey_id . '&response=' . $r['id'] ), 'dbtg_del_' . $r['id'] );
			printf(
				'<tr><td>#%d<br>%s</td><td>%s</td><td><details><summary>Toon antwoorden</summary><div class="dbtg-resp-detail">%s</div></details></td><td><a href="%s" style="color:#b32d2e" onclick="return confirm(\'Dit antwoord definitief verwijderen?\')">Verwijderen</a></td></tr>',
				(int) $nr--,
				esc_html( mysql2date( 'j M Y, H:i', $r['created_at'] ) ),
				$r['respondent'] ? esc_html( $r['respondent'] ) : '<em style="color:#646970">anoniem</em>',
				esc_html( DBTG_Survey_Schema::response_text( $schema, $r['answers'] ) ),
				esc_url( $del )
			);
		}
		echo '</tbody></table>';
	}

	public static function delete_response() {
		$survey_id = isset( $_GET['survey'] ) ? (int) $_GET['survey'] : 0;
		$id        = isset( $_GET['response'] ) ? (int) $_GET['response'] : 0;
		check_admin_referer( 'dbtg_del_' . $id );
		if ( ! current_user_can( dbtg_surveys_results_cap() ) ) {
			wp_die( 'Geen toegang.' );
		}
		DBTG_Survey_Responses::delete( $id, $survey_id );
		wp_safe_redirect( self::url( $survey_id, array( 'tab' => 'responses', 'deleted' => 1 ) ) );
		exit;
	}

	/**
	 * CSV export (UTF-8 with BOM, semicolon-separated so Excel opens it correctly in NL/BE locales).
	 */
	public static function csv() {
		$survey_id = isset( $_GET['survey'] ) ? (int) $_GET['survey'] : 0;
		check_admin_referer( 'dbtg_csv_' . $survey_id );
		if ( ! current_user_can( dbtg_surveys_results_cap() ) ) {
			wp_die( 'Geen toegang.' );
		}
		$schema = DBTG_Survey_Schema::get( $survey_id );
		$rows   = array_reverse( DBTG_Survey_Responses::all( $survey_id ) );
		$sep    = apply_filters( 'dbtg_surveys_csv_separator', ';' );

		$head = array( 'Nr', 'Datum', 'Invuller' );
		$cols = array();
		foreach ( DBTG_Survey_Schema::questions( $schema ) as $q ) {
			if ( 'grid' === $q['type'] ) {
				foreach ( $q['rows'] as $row ) {
					$head[] = $q['name'] . ' – ' . $row['label'];
					$cols[] = array( 'grid', $q['id'], $row['label'] );
				}
			} elseif ( 'choice' === $q['type'] ) {
				$head[] = $q['name'];
				$cols[] = array( 'choice', $q['id'] );
				if ( $q['comment'] ) {
					$head[] = $q['name'] . ' – toelichting';
					$cols[] = array( 'comment', $q['id'] );
				}
			} else {
				$head[] = $q['name'];
				$cols[] = array( 'plain', $q['id'] );
			}
		}

		$file = sanitize_file_name( 'antwoorden-' . ( get_post_field( 'post_name', $survey_id ) ?: $survey_id ) . '-' . gmdate( 'Y-m-d' ) . '.csv' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $file . '"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, $head, $sep );
		$nr = 0;
		foreach ( $rows as $r ) {
			$a    = $r['answers'];
			$line = array( ++$nr, $r['created_at'], $r['respondent'] );
			foreach ( $cols as $c ) {
				switch ( $c[0] ) {
					case 'grid':
						$line[] = isset( $a[ $c[1] ][ $c[2] ] ) ? $a[ $c[1] ][ $c[2] ] : '';
						break;
					case 'choice':
						$line[] = isset( $a[ $c[1] ] ) ? implode( ', ', (array) $a[ $c[1] ] ) : '';
						break;
					case 'comment':
						$line[] = isset( $a[ $c[1] . '__comment' ] ) ? $a[ $c[1] . '__comment' ] : '';
						break;
					default:
						$line[] = isset( $a[ $c[1] ] ) ? (string) $a[ $c[1] ] : '';
				}
			}
			// Guard against spreadsheet formula injection.
			$line = array_map( function ( $v ) {
				$v = (string) $v;
				return ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@' ), true ) && ! is_numeric( $v ) ) ? "'" . $v : $v;
			}, $line );
			fputcsv( $out, $line, $sep );
		}
		fclose( $out );
		exit;
	}
}
