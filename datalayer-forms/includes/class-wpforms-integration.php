<?php
/**
 * Integración con WPForms – captura envíos e inyecta push al dataLayer.
 *
 * @package DLF
 */

namespace DLF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Engancha en el proceso de envío de WPForms y prepara el objeto
 * dataLayer que se empujará desde el frontend.
 */
final class WPForms_Integration {

	/** @var self|null */
	private static ?self $instance = null;

	/** Almacena el push pendiente entre hooks (mismo request). */
	private ?array $pending_push = null;

	private function __construct() {
		// Procesar envío (antes de la respuesta AJAX)
		add_action( 'wpforms_process_complete', [ $this, 'on_process_complete' ], 10, 4 );

		// Inyectar en la respuesta AJAX de WPForms
		add_filter( 'wpforms_ajax_submit_success_response', [ $this, 'inject_datalayer_response' ], 10, 2 );

		// Encolar JS de frontend en páginas que tienen formularios
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend_assets' ] );
	}

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	// ────────────────────────────────────────────────────────────────────────

	/**
	 * Acción `wpforms_process_complete`.
	 * Construye el push a dataLayer y lo deja en caché para el filtro AJAX.
	 *
	 * @param array $fields     Campos enviados.
	 * @param array $entry      Datos del entry.
	 * @param array $form_data  Configuración del formulario.
	 * @param int   $entry_id   ID del entry guardado (0 si no se guarda).
	 */
	public function on_process_complete( array $fields, array $entry, array $form_data, int $entry_id ): void {
		$form_id = (int) $form_data['id'];
		$settings = Settings::get_instance();

		$form_config = $settings->get_form( $form_id );
		$use_default = null === $form_config || ! empty( $form_config['use_default'] );

		if ( $use_default ) {
			$push = $this->build_default_push( $form_id, $fields, $form_data );
		} else {
			$push = $this->build_custom_push( $form_id, $fields, $form_data, $form_config );
		}

		$this->pending_push = $push;
	}

	/**
	 * Filtro `wpforms_ajax_submit_success_response`.
	 * Añade la clave `dlf_push` a la respuesta JSON para que el JS la recoja.
	 */
	public function inject_datalayer_response( array $response, array $form_data ): array {
		if ( ! empty( $this->pending_push ) ) {
			$response['dlf_push']  = $this->pending_push;
			$this->pending_push = null;
		}
		return $response;
	}

	/**
	 * Encola el script de frontend.
	 * Lo encolamos siempre que WPForms esté presente en el front;
	 * el JS sólo actúa cuando llega `dlf_push` en la respuesta AJAX.
	 */
	public function enqueue_frontend_assets(): void {
		if ( is_admin() ) {
			return;
		}

		wp_enqueue_script(
			'dlf-frontend',
			DLF_PLUGIN_URL . 'assets/js/frontend.js',
			[ 'jquery' ],
			DLF_VERSION,
			true
		);
	}

	// ── Constructores de push ────────────────────────────────────────────────

	/**
	 * Push predeterminado: event + form_id + todos los campos.
	 */
	private function build_default_push( int $form_id, array $fields, array $form_data ): array {
		$default = Settings::get_instance()->get_default();

		$data = [];
		foreach ( $fields as $field ) {
			$key          = $this->field_key( $field );
			$data[ $key ] = $this->field_value( $field );
		}

		return [
			'event'   => ! empty( $default['event'] ) ? $default['event'] : 'form_submission',
			'form_id' => $form_id,
			'data'    => $data,
		];
	}

	/**
	 * Push personalizado: sólo campos seleccionados, con etiquetas custom.
	 */
	private function build_custom_push( int $form_id, array $fields, array $form_data, array $form_config ): array {
		$event = ! empty( $form_config['event'] )
			? $form_config['event']
			: Settings::get_instance()->get_default()['event'];

		$field_config = $form_config['fields'] ?? [];

		$data = [];
		foreach ( $fields as $field ) {
			$fid = (int) $field['id'];

			// Si hay configuración explícita para este campo
			if ( isset( $field_config[ $fid ] ) ) {
				if ( empty( $field_config[ $fid ]['include'] ) ) {
					continue; // excluido
				}
				$key = ! empty( $field_config[ $fid ]['label'] )
					? sanitize_key( $field_config[ $fid ]['label'] )
					: $this->field_key( $field );
			} else {
				// Sin configuración individual → incluir con clave auto
				$key = $this->field_key( $field );
			}

			$data[ $key ] = $this->field_value( $field );
		}

		return [
			'event'   => $event,
			'form_id' => $form_id,
			'data'    => $data,
		];
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	/**
	 * Genera la clave para un campo:
	 * prioridad → slug del nombre → id del campo.
	 */
	private function field_key( array $field ): string {
		if ( ! empty( $field['name'] ) ) {
			return sanitize_key( $field['name'] );
		}
		return 'field_' . $field['id'];
	}

	/** Normaliza el valor del campo a string. */
	private function field_value( array $field ): string {
		return isset( $field['value'] ) ? (string) $field['value'] : '';
	}

	// ── API pública ──────────────────────────────────────────────────────────

	/**
	 * Devuelve los formularios WPForms disponibles.
	 *
	 * @return array<int, string>  map form_id => form_title
	 */
	public static function get_forms(): array {
		if ( ! function_exists( 'wpforms' ) ) {
			return [];
		}

		$raw = wpforms()->form->get( '', [ 'orderby' => 'title', 'order' => 'ASC' ] );

		if ( empty( $raw ) || ! is_array( $raw ) ) {
			return [];
		}

		$forms = [];
		foreach ( $raw as $form ) {
			$forms[ (int) $form->ID ] = $form->post_title;
		}

		return $forms;
	}

	/**
	 * Devuelve los campos de un formulario WPForms.
	 *
	 * @param int $form_id
	 * @return array<int, array{label:string, type:string}>
	 */
	public static function get_form_fields( int $form_id ): array {
		if ( ! function_exists( 'wpforms' ) ) {
			return [];
		}

		$form = wpforms()->form->get( $form_id );
		if ( ! $form ) {
			return [];
		}

		$form_data = wpforms_decode( $form->post_content );
		if ( empty( $form_data['fields'] ) ) {
			return [];
		}

		$fields = [];
		foreach ( $form_data['fields'] as $field ) {
			$fields[ (int) $field['id'] ] = [
				'label' => $field['label'] ?? 'Campo ' . $field['id'],
				'type'  => $field['type'] ?? 'text',
			];
		}

		return $fields;
	}
}
