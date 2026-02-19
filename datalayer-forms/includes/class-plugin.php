<?php
/**
 * Clase principal del plugin – bootstrap y registro de hooks.
 *
 * @package DLF
 */

namespace DLF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Singleton que arranca todos los módulos.
 */
final class Plugin {

	/** @var self|null */
	private static ?self $instance = null;

	private function __construct() {
		$this->load_textdomain();
		$this->register_modules();
	}

	/** Devuelve la instancia única. */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Carga traducciones. */
	private function load_textdomain(): void {
		load_plugin_textdomain(
			'datalayer-forms',
			false,
			dirname( plugin_basename( DLF_PLUGIN_FILE ) ) . '/languages'
		);
	}

	/** Instancia y registra cada módulo. */
	private function register_modules(): void {
		// Módulo de ajustes / helpers
		Settings::get_instance();

		// Módulo de admin (sólo en escritorio)
		if ( is_admin() ) {
			Admin::get_instance();
		}

		// Integración con proveedores de formularios
		if ( $this->is_plugin_active( 'wpforms-lite/wpforms.php' )
			|| $this->is_plugin_active( 'wpforms/wpforms.php' ) ) {
			WPForms_Integration::get_instance();
		}
	}

	/** Comprueba si un plugin está activo. */
	private function is_plugin_active( string $plugin ): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( $plugin );
	}

	// ── Hooks del ciclo de vida ──────────────────────────────────────────────

	/** Tareas de activación. */
	public static function activate(): void {
		// Crea opción inicial si no existe
		if ( false === get_option( DLF_OPTION_KEY ) ) {
			add_option( DLF_OPTION_KEY, self::default_options() );
		}
	}

	/** Tareas de desactivación (no eliminamos datos). */
	public static function deactivate(): void {
		// Nada por ahora
	}

	/** Estructura por defecto de la opción. */
	public static function default_options(): array {
		return [
			'default' => [
				'event'   => 'form_submission',
			],
			'forms'   => [],
		];
	}
}
