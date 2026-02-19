<?php
/**
 * Helper de ajustes – lectura y escritura de la opción principal.
 *
 * @package DLF
 */

namespace DLF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Centraliza el acceso a la opción `datalayer_forms_settings`.
 */
final class Settings {

	/** @var self|null */
	private static ?self $instance = null;

	/** Caché en memoria de la opción. */
	private array $data = [];

	private function __construct() {
		$this->load();
	}

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Carga desde BD. */
	private function load(): void {
		$raw = get_option( DLF_OPTION_KEY, [] );
		$this->data = is_array( $raw ) ? $raw : [];

		// Fusionar con defaults
		$defaults   = Plugin::default_options();
		$this->data = array_replace_recursive( $defaults, $this->data );
	}

	/** Recarga desde BD (útil tras guardar). */
	public function reload(): void {
		$this->load();
	}

	// ── DEFAULT ─────────────────────────────────────────────────────────────

	/** Devuelve la configuración predeterminada. */
	public function get_default(): array {
		return $this->data['default'] ?? [ 'event' => 'form_submission' ];
	}

	/** Guarda la configuración predeterminada. */
	public function save_default( array $default ): void {
		$this->data['default'] = [
			'event' => sanitize_text_field( $default['event'] ?? 'form_submission' ),
		];
		$this->persist();
	}

	// ── FORMS ────────────────────────────────────────────────────────────────

	/** Devuelve la configuración de todos los formularios. */
	public function get_all_forms(): array {
		return $this->data['forms'] ?? [];
	}

	/** Devuelve la configuración de un formulario concreto o null. */
	public function get_form( int $form_id ): ?array {
		return $this->data['forms'][ $form_id ] ?? null;
	}

	/**
	 * Guarda la configuración de un formulario.
	 *
	 * @param int   $form_id ID del formulario.
	 * @param array $config  Datos validados.
	 */
	public function save_form( int $form_id, array $config ): void {
		$this->data['forms'][ $form_id ] = $this->sanitize_form_config( $config );
		$this->persist();
	}

	/** Elimina la configuración individual de un formulario. */
	public function delete_form( int $form_id ): void {
		unset( $this->data['forms'][ $form_id ] );
		$this->persist();
	}

	/** Persiste el array en BD. */
	private function persist(): void {
		update_option( DLF_OPTION_KEY, $this->data, false );
	}

	// ── Sanitización ─────────────────────────────────────────────────────────

	/** Sanitiza la configuración individual de un formulario. */
	private function sanitize_form_config( array $config ): array {
		$clean = [
			'use_default' => (bool) ( $config['use_default'] ?? true ),
			'event'       => sanitize_text_field( $config['event'] ?? '' ),
			'fields'      => [],
		];

		if ( ! empty( $config['fields'] ) && is_array( $config['fields'] ) ) {
			foreach ( $config['fields'] as $field_id => $field ) {
				$clean['fields'][ absint( $field_id ) ] = [
					'include' => (bool) ( $field['include'] ?? true ),
					'label'   => sanitize_text_field( $field['label'] ?? '' ),
				];
			}
		}

		return $clean;
	}
}
