<?php
/**
 * Storage of survey responses in a custom table.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DBTG_Survey_Responses {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'dbtg_survey_responses';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				survey_id bigint(20) unsigned NOT NULL,
				created_at datetime NOT NULL,
				respondent varchar(255) NOT NULL DEFAULT '',
				answers longtext NOT NULL,
				ip_hash char(64) NOT NULL DEFAULT '',
				user_agent varchar(255) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY survey_id (survey_id)
			) {$charset};"
		);
		update_option( 'dbtg_surveys_db_version', DBTG_SURVEYS_DB_VERSION );
	}

	public static function insert( $survey_id, array $answers, $respondent = '' ) {
		global $wpdb;
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$ok = $wpdb->insert(
			self::table(),
			array(
				'survey_id'  => (int) $survey_id,
				'created_at' => current_time( 'mysql' ),
				'respondent' => $respondent,
				'answers'    => wp_json_encode( $answers, JSON_UNESCAPED_UNICODE ),
				'ip_hash'    => $ip ? hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ) : '',
				'user_agent' => mb_substr( $ua, 0, 255 ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	public static function count( $survey_id ) {
		global $wpdb;
		$t = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE survey_id = %d", $survey_id ) );
	}

	/**
	 * Count recent responses from the same IP (simple flood protection).
	 */
	public static function recent_from_ip( $survey_id, $minutes = 10 ) {
		global $wpdb;
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! $ip ) {
			return 0;
		}
		$t     = self::table();
		$since = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - $minutes * 60 );
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t} WHERE survey_id = %d AND ip_hash = %s AND created_at >= %s",
				$survey_id,
				hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ),
				$since
			)
		);
	}

	/**
	 * @return array<int, array{id:int, created_at:string, respondent:string, answers:array}>
	 */
	public static function all( $survey_id ) {
		global $wpdb;
		$t    = self::table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, created_at, respondent, answers FROM {$t} WHERE survey_id = %d ORDER BY created_at DESC, id DESC", $survey_id ), ARRAY_A );
		foreach ( $rows as &$r ) {
			$r['id']      = (int) $r['id'];
			$dec          = json_decode( $r['answers'], true );
			$r['answers'] = is_array( $dec ) ? $dec : array();
		}
		return $rows;
	}

	public static function delete( $id, $survey_id ) {
		global $wpdb;
		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id, 'survey_id' => (int) $survey_id ), array( '%d', '%d' ) );
	}

	public static function delete_for_survey( $survey_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'survey_id' => (int) $survey_id ), array( '%d' ) );
	}
}
