<?php
/**
 * NSOL Margin Ledger for WooCommerce - Core Constants
 *
 * @package   NSOL\MarginLedger\Core
 * @since     1.0.0
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Plugin version.
 */
defined( 'NSOLML_VERSION' ) || define( 'NSOLML_VERSION', '1.0.0' );

/**
 * Plugin file path.
 */
defined( 'NSOLML_PLUGIN_FILE' ) || define( 'NSOLML_PLUGIN_FILE', dirname( __DIR__, 2 ) . '/nsol-margin-ledger-for-woocommerce.php' );

/**
 * Plugin directory path.
 */
defined( 'NSOLML_PLUGIN_DIR' ) || define( 'NSOLML_PLUGIN_DIR', plugin_dir_path( NSOLML_PLUGIN_FILE ) );

/**
 * Plugin directory URL.
 */
defined( 'NSOLML_PLUGIN_URL' ) || define( 'NSOLML_PLUGIN_URL', plugin_dir_url( NSOLML_PLUGIN_FILE ) );

/**
 * Plugin basename.
 */
defined( 'NSOLML_PLUGIN_BASENAME' ) || define( 'NSOLML_PLUGIN_BASENAME', plugin_basename( NSOLML_PLUGIN_FILE ) );

/**
 * Includes directory path.
 */
defined( 'NSOLML_INCLUDES_DIR' ) || define( 'NSOLML_INCLUDES_DIR', NSOLML_PLUGIN_DIR . 'includes' );

/**
 * Assets directory path.
 */
defined( 'NSOLML_ASSETS_DIR' ) || define( 'NSOLML_ASSETS_DIR', NSOLML_PLUGIN_DIR . 'assets' );

/**
 * Assets directory URL.
 */
defined( 'NSOLML_ASSETS_URL' ) || define( 'NSOLML_ASSETS_URL', NSOLML_PLUGIN_URL . 'assets' );

/**
 * CSS directory URL.
 */
defined( 'NSOLML_CSS_URL' ) || define( 'NSOLML_CSS_URL', NSOLML_ASSETS_URL . '/css' );

/**
 * JS directory URL.
 */
defined( 'NSOLML_JS_URL' ) || define( 'NSOLML_JS_URL', NSOLML_ASSETS_URL . '/js' );

/**
 * Images directory URL.
 */
defined( 'NSOLML_IMAGES_URL' ) || define( 'NSOLML_IMAGES_URL', NSOLML_ASSETS_URL . '/images' );

/**
 * Icons directory URL.
 */
defined( 'NSOLML_ICONS_URL' ) || define( 'NSOLML_ICONS_URL', NSOLML_ASSETS_URL . '/icons' );

/**
 * Templates directory path.
 */
defined( 'NSOLML_TEMPLATES_DIR' ) || define( 'NSOLML_TEMPLATES_DIR', NSOLML_PLUGIN_DIR . 'templates' );

/**
 * Languages directory path.
 */
defined( 'NSOLML_LANGUAGES_DIR' ) || define( 'NSOLML_LANGUAGES_DIR', NSOLML_PLUGIN_DIR . 'languages' );

/**
 * Database option name for schema version.
 */
defined( 'NSOLML_DB_VERSION_OPTION' ) || define( 'NSOLML_DB_VERSION_OPTION', 'nsolml_db_version' );

/**
 * Current database schema version.
 */
defined( 'NSOLML_DB_VERSION' ) || define( 'NSOLML_DB_VERSION', '1.4.0' );

/**
 * Plugin option group name.
 */
defined( 'NSOLML_OPTION_GROUP' ) || define( 'NSOLML_OPTION_GROUP', 'nsolml_settings' );

/**
 * Capability prefix.
 */
defined( 'NSOLML_CAP_PREFIX' ) || define( 'NSOLML_CAP_PREFIX', 'nsolml_' );

/**
 * Default number of items per page for pagination.
 */
defined( 'NSOLML_PER_PAGE' ) || define( 'NSOLML_PER_PAGE', 25 );

/**
 * Default cache TTL in seconds (1 hour).
 */
defined( 'NSOLML_CACHE_TTL_SHORT' ) || define( 'NSOLML_CACHE_TTL_SHORT', 3600 );

/**
 * Default cache TTL in seconds (24 hours).
 */
defined( 'NSOLML_CACHE_TTL_LONG' ) || define( 'NSOLML_CACHE_TTL_LONG', 86400 );

/**
 * Default batch size for background jobs.
 */
defined( 'NSOLML_BATCH_SIZE' ) || define( 'NSOLML_BATCH_SIZE', 100 );

/**
 * Maximum number of retry attempts for failed jobs.
 */
defined( 'NSOLML_MAX_RETRIES' ) || define( 'NSOLML_MAX_RETRIES', 5 );

/**
 * Minimum PHP version required.
 */
defined( 'NSOLML_MIN_PHP_VERSION' ) || define( 'NSOLML_MIN_PHP_VERSION', '8.1.0' );

/**
 * Minimum WordPress version required.
 */
defined( 'NSOLML_MIN_WP_VERSION' ) || define( 'NSOLML_MIN_WP_VERSION', '6.4.0' );

/**
 * Minimum WooCommerce version required.
 */
defined( 'NSOLML_MIN_WC_VERSION' ) || define( 'NSOLML_MIN_WC_VERSION', '8.0.0' );
