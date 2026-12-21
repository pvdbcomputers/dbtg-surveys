<?php
/**
 * Survey schema: defaults, sanitising, answer collection and formatting.
 *
 * A survey is stored as JSON in post meta `_dbtg_schema`:
 * {
 *   "header":  { "logo": "url", "bars": ["line 1", "line 2"] },
 *   "intro":   "html",
 *   "footer":  "text",
 *   "theme":   { "primary": "#009FE3", "dark": "#0D2C3B" },
 *   "submit_label": "Send my feedback",
 *   "thank_you":    "html",
 *   "sections": [ { "title": "1. Overall", "questions": [ {question}, ... ] } ]
 * }
 *
 * Question types: stars, text, short, email, choice, grid, info.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DBTG_Survey_Schema {

	const TYPES = array( 'stars', 'text', 'short', 'email', 'choice', 'grid', 'info' );

	public static function type_labels() {
		return array(
			'stars'  => 'Sterren (1-5)',
			'text'   => 'Open vraag (lang)',
			'short'  => 'Open vraag (kort)',
			'email'  => 'E-mailadres',
			'choice' => 'Meerkeuze',
			'grid'   => 'Matrix / tabel',
			'info'   => 'Alleen tekst (geen vraag)',
		);
	}

	public static function defaults() {
		return array(
			'header'       => array(
				'logo' => '',
				'bars' => array(),
			),
			'intro'        => '',
			'footer'       => '',
			'theme'        => array(
				'primary' => '#009FE3',
				'dark'    => '#0D2C3B',
			),
			'submit_label' => 'Send my feedback',
			'thank_you'    => '<p><strong>Thank you!</strong> Your feedback has been received.</p>',
			'sections'     => array(),
		);
	}

	/**
	 * Get the (sanitised) schema of a survey post.
	 */
	public static function get( $post_id ) {
		$raw = get_post_meta( $post_id, '_dbtg_schema', true );
		$arr = is_string( $raw ) ? json_decode( $raw, true ) : null;
		return self::sanitize( is_array( $arr ) ? $arr : array() );
	}

	public static function save( $post_id, array $schema ) {
		$clean = self::sanitize( $schema );
		update_post_meta( $post_id, '_dbtg_schema', wp_slash( wp_json_encode( $clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) );
		return $clean;
	}

	private static function color( $value, $fallback ) {
		$c = sanitize_hex_color( is_string( $value ) ? trim( $value ) : '' );
		return $c ? $c : $fallback;
	}

	private static function str( $v ) {
		return is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
	}

	private static function bool( $v ) {
		return ! empty( $v ) && 'false' !== $v && '0' !== $v;
	}

	public static function sanitize( array $in ) {
		$d   = self::defaults();
		$out = $d;

		$header             = isset( $in['header'] ) && is_array( $in['header'] ) ? $in['header'] : array();
		$out['header']['logo'] = isset( $header['logo'] ) ? esc_url_raw( (string) $header['logo'] ) : '';
		$bars = isset( $header['bars'] ) && is_array( $header['bars'] ) ? $header['bars'] : array();
		$out['header']['bars'] = array_values( array_filter( array_map( array( __CLASS__, 'str' ), $bars ), 'strlen' ) );

		$out['intro']        = isset( $in['intro'] ) ? wp_kses_post( (string) $in['intro'] ) : '';
		$out['footer']       = isset( $in['footer'] ) ? self::str( $in['footer'] ) : '';
		$out['thank_you']    = isset( $in['thank_you'] ) ? wp_kses_post( (string) $in['thank_you'] ) : $d['thank_you'];
		$out['submit_label'] = isset( $in['submit_label'] ) && '' !== self::str( $in['submit_label'] ) ? self::str( $in['submit_label'] ) : $d['submit_label'];

		$theme                   = isset( $in['theme'] ) && is_array( $in['theme'] ) ? $in['theme'] : array();
		$out['theme']['primary'] = self::color( isset( $theme['primary'] ) ? $theme['primary'] : '', $d['theme']['primary'] );
		$out['theme']['dark']    = self::color( isset( $theme['dark'] ) ? $theme['dark'] : '', $d['theme']['dark'] );

		$out['sections'] = array();
		$used_ids        = array();
		$sections        = isset( $in['sections'] ) && is_array( $in['sections'] ) ? $in['sections'] : array();
		foreach ( $sections as $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$sec = array(
				'title'     => isset( $s['title'] ) ? self::str( $s['title'] ) : '',
				'questions' => array(),
			);
			$qs  = isset( $s['questions'] ) && is_array( $s['questions'] ) ? $s['questions'] : array();
			foreach ( $qs as $q ) {
				if ( ! is_array( $q ) ) {
					continue;
				}
				$clean = self::sanitize_question( $q, $used_ids );
				if ( $clean ) {
					$sec['questions'][] = $clean;
				}
			}
			$out['sections'][] = $sec;
		}
		return $out;
	}

	private static function sanitize_question( array $q, array &$used_ids ) {
		$type = isset( $q['type'] ) ? sanitize_key( $q['type'] ) : 'text';
		if ( ! in_array( $type, self::TYPES, true ) ) {
			$type = 'text';
		}
		$label = isset( $q['label'] ) ? wp_kses( (string) $q['label'], array( 'strong' => array(), 'em' => array(), 'br' => array(), 'a' => array( 'href' => array(), 'target' => array() ) ) ) : '';

		$id = isset( $q['id'] ) ? sanitize_key( $q['id'] ) : '';
		if ( '' === $id ) {
			$id = sanitize_key( substr( sanitize_title( wp_strip_all_tags( $label ) ), 0, 40 ) );
		}
		if ( '' === $id ) {
			$id = 'q';
		}
		$base = $id;
		$n    = 2;
		while ( in_array( $id, $used_ids, true ) ) {
			$id = $base . '_' . $n++;
		}
		$used_ids[] = $id;

		$out = array(
			'id'         => $id,
			'type'       => $type,
			'label'      => $label,
			'name'       => isset( $q['name'] ) && '' !== self::str( $q['name'] ) ? self::str( $q['name'] ) : wp_strip_all_tags( $label ),
			'hint'       => isset( $q['hint'] ) ? self::str( $q['hint'] ) : '',
			'required'   => isset( $q['required'] ) && self::bool( $q['required'] ),
			'respondent' => isset( $q['respondent'] ) && self::bool( $q['respondent'] ),
		);

		if ( in_array( $type, array( 'short', 'text', 'email' ), true ) ) {
			$out['placeholder'] = isset( $q['placeholder'] ) ? self::str( $q['placeholder'] ) : '';
		}
		if ( 'stars' === $type ) {
			$scale        = isset( $q['scale'] ) ? (int) $q['scale'] : 5;
			$out['scale'] = max( 2, min( 10, $scale ) );
		}
		if ( 'choice' === $type ) {
			$opts                  = isset( $q['options'] ) && is_array( $q['options'] ) ? $q['options'] : array();
			$out['options']        = array_values( array_filter( array_map( array( __CLASS__, 'str' ), $opts ), 'strlen' ) );
			$out['multiple']       = isset( $q['multiple'] ) && self::bool( $q['multiple'] );
			$out['comment']        = isset( $q['comment'] ) && self::bool( $q['comment'] );
			$out['comment_label']  = isset( $q['comment_label'] ) && '' !== self::str( $q['comment_label'] ) ? self::str( $q['comment_label'] ) : 'Feel free to elaborate';
		}
		if ( 'grid' === $type ) {
			$rows = isset( $q['rows'] ) && is_array( $q['rows'] ) ? $q['rows'] : array();
			$out['rows'] = array();
			foreach ( $rows as $r ) {
				if ( is_string( $r ) ) {
					$r = array( 'label' => $r );
				}
				if ( ! is_array( $r ) ) {
					continue;
				}
				$label_r = isset( $r['label'] ) ? self::str( $r['label'] ) : '';
				if ( '' === $label_r ) {
					continue;
				}
				$out['rows'][] = array(
					'label' => $label_r,
					'sub'   => isset( $r['sub'] ) ? self::str( $r['sub'] ) : '',
				);
			}
			$cols           = isset( $q['columns'] ) && is_array( $q['columns'] ) ? $q['columns'] : array( '1', '2', '3', '4', '5' );
			$out['columns'] = array_values( array_filter( array_map( array( __CLASS__, 'str' ), $cols ), 'strlen' ) );
			if ( ! $out['columns'] ) {
				$out['columns'] = array( '1', '2', '3', '4', '5' );
			}
			$out['row_header'] = isset( $q['row_header'] ) ? self::str( $q['row_header'] ) : '';
		}
		return $out;
	}

	/**
	 * All answerable questions, flattened.
	 */
	public static function questions( array $schema ) {
		$list = array();
		foreach ( $schema['sections'] as $s ) {
			foreach ( $s['questions'] as $q ) {
				if ( 'info' !== $q['type'] ) {
					$list[] = $q;
				}
			}
		}
		return $list;
	}

	/**
	 * Read answers from a submitted array (e.g. $_POST['a']).
	 *
	 * @return array{answers: array, errors: array}
	 */
	public static function collect( array $schema, $input ) {
		$input   = is_array( $input ) ? wp_unslash( $input ) : array();
		$answers = array();
		$errors  = array();

		foreach ( self::questions( $schema ) as $q ) {
			$id  = $q['id'];
			$raw = isset( $input[ $id ] ) ? $input[ $id ] : null;
			$val = null;

			switch ( $q['type'] ) {
				case 'stars':
					$n = is_scalar( $raw ) ? (int) $raw : 0;
					if ( $n >= 1 && $n <= $q['scale'] ) {
						$val = $n;
					}
					break;
				case 'text':
					$v = is_scalar( $raw ) ? trim( sanitize_textarea_field( (string) $raw ) ) : '';
					$val = '' !== $v ? mb_substr( $v, 0, 10000 ) : null;
					break;
				case 'short':
					$v = is_scalar( $raw ) ? trim( sanitize_text_field( (string) $raw ) ) : '';
					$val = '' !== $v ? mb_substr( $v, 0, 500 ) : null;
					break;
				case 'email':
					$v = is_scalar( $raw ) ? trim( sanitize_email( (string) $raw ) ) : '';
					if ( '' !== $v && is_email( $v ) ) {
						$val = $v;
					} elseif ( is_scalar( $raw ) && '' !== trim( (string) $raw ) ) {
						$errors[ $id ] = 'Please enter a valid email address.';
					}
					break;
				case 'choice':
					if ( $q['multiple'] ) {
						$picked = is_array( $raw ) ? array_map( 'strval', $raw ) : array();
						$picked = array_values( array_intersect( $q['options'], $picked ) );
						$val    = $picked ? $picked : null;
					} else {
						$v   = is_scalar( $raw ) ? (string) $raw : '';
						$val = in_array( $v, $q['options'], true ) ? $v : null;
					}
					if ( $q['comment'] ) {
						$c = isset( $input[ $id . '__comment' ] ) && is_scalar( $input[ $id . '__comment' ] ) ? trim( sanitize_textarea_field( (string) $input[ $id . '__comment' ] ) ) : '';
						if ( '' !== $c ) {
							$answers[ $id . '__comment' ] = mb_substr( $c, 0, 10000 );
						}
					}
					break;
				case 'grid':
					$raw  = is_array( $raw ) ? $raw : array();
					$grid = array();
					foreach ( $q['rows'] as $i => $row ) {
						$v = isset( $raw[ $i ] ) && is_scalar( $raw[ $i ] ) ? (string) $raw[ $i ] : '';
						if ( in_array( $v, $q['columns'], true ) ) {
							$grid[ $row['label'] ] = $v;
						}
					}
					$val = $grid ? $grid : null;
					break;
			}

			if ( null !== $val ) {
				$answers[ $id ] = $val;
			} elseif ( $q['required'] && ! isset( $errors[ $id ] ) ) {
				$errors[ $id ] = 'This question is required.';
			}
		}
		return array(
			'answers' => $answers,
			'errors'  => $errors,
		);
	}

	/**
	 * Plain-text value of one answer (for CSV, email, lists).
	 */
	public static function answer_text( array $q, array $answers ) {
		$id = $q['id'];
		if ( ! isset( $answers[ $id ] ) && ! isset( $answers[ $id . '__comment' ] ) ) {
			return '';
		}
		$v = isset( $answers[ $id ] ) ? $answers[ $id ] : '';
		switch ( $q['type'] ) {
			case 'stars':
				$t = '' !== $v ? $v . '/' . $q['scale'] : '';
				break;
			case 'choice':
				$t = is_array( $v ) ? implode( ', ', $v ) : (string) $v;
				if ( ! empty( $answers[ $id . '__comment' ] ) ) {
					$t .= ( '' !== $t ? ' – ' : '' ) . $answers[ $id . '__comment' ];
				}
				break;
			case 'grid':
				$parts = array();
				foreach ( (array) $v as $row => $col ) {
					$parts[] = $row . ': ' . $col;
				}
				$t = implode( "\n", $parts );
				break;
			default:
				$t = (string) $v;
		}
		return $t;
	}

	/**
	 * Plain-text summary of a whole response.
	 */
	public static function response_text( array $schema, array $answers ) {
		$lines = array();
		foreach ( self::questions( $schema ) as $q ) {
			$t = self::answer_text( $q, $answers );
			if ( 'grid' === $q['type'] && '' !== $t ) {
				$t = "\n  - " . str_replace( "\n", "\n  - ", $t );
			}
			$lines[] = $q['name'] . ': ' . ( '' !== $t ? $t : '(no answer)' );
		}
		return implode( "\n\n", $lines );
	}

	/**
	 * Respondent label from questions flagged "respondent".
	 */
	public static function respondent( array $schema, array $answers ) {
		$parts = array();
		foreach ( self::questions( $schema ) as $q ) {
			if ( $q['respondent'] && ! empty( $answers[ $q['id'] ] ) && is_string( $answers[ $q['id'] ] ) ) {
				$parts[] = $answers[ $q['id'] ];
			}
		}
		return mb_substr( implode( ' · ', $parts ), 0, 250 );
	}
}
