<?php
/**
 * Plugin Name:       DBTG Surveys
 * Description:       Surveys maken, importeren (JSON) en publiceren via shortcode. Alle antwoorden worden opgeslagen en zijn per survey te bekijken en te exporteren (CSV).
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            DBTG
 * License:           GPL-2.0-or-later
 * Text Domain:       dbtg-surveys
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DBTG_SURVEYS_VERSION', '1.0.1' );
define( 'DBTG_SURVEYS_DB_VERSION', '1' );
define( 'DBTG_SURVEYS_FILE', __FILE__ );
define( 'DBTG_SURVEYS_DIR', plugin_dir_path( __FILE__ ) );
define( 'DBTG_SURVEYS_URL', plugin_dir_url( __FILE__ ) );
define( 'DBTG_SURVEYS_CPT', 'dbtg_survey' );

require_once DBTG_SURVEYS_DIR . 'includes/class-schema.php';
require_once DBTG_SURVEYS_DIR . 'includes/class-responses.php';
require_once DBTG_SURVEYS_DIR . 'includes/class-frontend.php';
require_once DBTG_SURVEYS_DIR . 'includes/class-admin.php';
require_once DBTG_SURVEYS_DIR . 'includes/class-results.php';

/**
 * Capability required to see results (filterable).
 */
function dbtg_surveys_results_cap() {
	return apply_filters( 'dbtg_surveys_results_capability', 'edit_others_posts' );
}

register_activation_hook( __FILE__, function () {
	DBTG_Survey_Responses::install();
	DBTG_Survey_Admin::register_cpt();
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, function () {
	flush_rewrite_rules();
} );

add_action( 'plugins_loaded', function () {
	if ( get_option( 'dbtg_surveys_db_version' ) !== DBTG_SURVEYS_DB_VERSION ) {
		DBTG_Survey_Responses::install();
	}
	DBTG_Survey_Frontend::init();
	DBTG_Survey_Admin::init();
	DBTG_Survey_Results::init();
} );
