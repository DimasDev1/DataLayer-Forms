<?php
/**
 * Plugin Name:       DataLayer Forms
 * Plugin URI:        https://example.com/datalayer-forms
 * Description:       Detecta formularios de WPForms (y próximamente Elementor, CF7) y permite configurar pushes al dataLayer de GTM por formulario, con configuración predeterminada y configuraciones individuales.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Tu Nombre
 * Author URI:        https://example.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       datalayer-forms
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ── Constantes ──────────────────────────────────────────────────────────────
define( 'DLF_VERSION',     '1.0.0' );
define( 'DLF_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'DLF_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'DLF_PLUGIN_FILE', __FILE__ );
define( 'DLF_OPTION_KEY',  'datalayer_forms_settings' );

// ── Carga automática de clases ───────────────────────────────────────────────
spl_autoload_register( function ( string $class_name ): void {
	$prefix = 'DLF\\';
	$base   = DLF_PLUGIN_DIR . 'includes/';

	if ( strncmp( $prefix, $class_name, strlen( $prefix ) ) !== 0 ) {
		return;
	}

	$relative = substr( $class_name, strlen( $prefix ) );
	$file     = $base . 'class-' . strtolower( str_replace( '\\', '-', $relative ) ) . '.php';

	if ( file_exists( $file ) ) {
		require $file;
	}
} );

// ── Activación / desactivación ───────────────────────────────────────────────
register_activation_hook( __FILE__, [ '\\DLF\\Plugin', 'activate' ] );
register_deactivation_hook( __FILE__, [ '\\DLF\\Plugin', 'deactivate' ] );

// ── Arranque ─────────────────────────────────────────────────────────────────
add_action( 'plugins_loaded', function (): void {
	\DLF\Plugin::get_instance();
} );
