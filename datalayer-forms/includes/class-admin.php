<?php
/**
 * Módulo de administración – páginas de ajustes.
 *
 * @package DLF
 */

namespace DLF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registra el menú de admin, procesa el guardado y renderiza las vistas.
 */
final class Admin {

	/** @var self|null */
	private static ?self $instance = null;

	private function __construct() {
		add_action( 'admin_menu',             [ $this, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts',  [ $this, 'enqueue_assets' ] );
		add_action( 'wp_ajax_dlf_get_form_fields', [ $this, 'ajax_get_form_fields' ] );
		add_action( 'wp_ajax_dlf_save_form',       [ $this, 'ajax_save_form' ] );
		add_action( 'wp_ajax_dlf_delete_form',     [ $this, 'ajax_delete_form' ] );
		add_action( 'wp_ajax_dlf_get_urls',        [ $this, 'ajax_get_urls' ] );
	}

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	// ── Menú ─────────────────────────────────────────────────────────────────

	public function register_menu(): void {
		add_options_page(
			__( 'DataLayer Forms', 'datalayer-forms' ),
			__( 'DataLayer Forms', 'datalayer-forms' ),
			'manage_options',
			'datalayer-forms',
			[ $this, 'render_page' ]
		);
	}

	// ── Assets ───────────────────────────────────────────────────────────────

	public function enqueue_assets( string $hook ): void {
		if ( 'settings_page_datalayer-forms' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'dlf-admin',
			DLF_PLUGIN_URL . 'assets/css/admin.css',
			[],
			DLF_VERSION
		);

		wp_enqueue_script(
			'dlf-admin',
			DLF_PLUGIN_URL . 'assets/js/admin.js',
			[ 'jquery' ],
			DLF_VERSION,
			true
		);

		wp_localize_script( 'dlf-admin', 'dlfAdmin', [
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( 'dlf_admin_nonce' ),
			'i18n'      => [
				'loading'      => __( 'Cargando…', 'datalayer-forms' ),
				'saved'        => __( '¡Guardado!', 'datalayer-forms' ),
				'error'        => __( 'Error al guardar.', 'datalayer-forms' ),
				'confirmReset' => __( '¿Eliminar configuración individual y usar la predeterminada?', 'datalayer-forms' ),
				'noUrls'       => __( 'No se encontraron URLs para este formulario.', 'datalayer-forms' ),
			],
		] );
	}

	// ── Página principal ─────────────────────────────────────────────────────

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permiso para acceder a esta página.', 'datalayer-forms' ) );
		}

		// Procesar guardado del formulario predeterminado
		if ( isset( $_POST['dlf_save_default'], $_POST['dlf_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dlf_nonce'] ) ), 'dlf_save_default' ) ) {
			$this->process_save_default();
		}

		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'default';
		$tabs = [
			'default' => __( 'Configuración predeterminada', 'datalayer-forms' ),
			'forms'   => __( 'Formularios', 'datalayer-forms' ),
		];

		?>
		<div class="wrap dlf-wrap">
			<h1><?php esc_html_e( 'DataLayer Forms', 'datalayer-forms' ); ?></h1>

			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', $key ) ); ?>"
					   class="nav-tab <?php echo $tab === $key ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<div class="dlf-tab-content">
				<?php
				match ( $tab ) {
					'forms'   => $this->render_tab_forms(),
					default   => $this->render_tab_default(),
				};
				?>
			</div>
		</div>

		<?php $this->render_form_modal(); ?>
		<?php
	}

	// ── Tab: Configuración predeterminada ────────────────────────────────────

	private function render_tab_default(): void {
		$settings = Settings::get_instance();
		$default  = $settings->get_default();
		?>
		<div class="dlf-card">
			<h2><?php esc_html_e( 'Push predeterminado al dataLayer', 'datalayer-forms' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Se aplica a los formularios que no tengan configuración individual. El push tendrá esta estructura:', 'datalayer-forms' ); ?>
			</p>

			<div class="dlf-code-preview">
<pre>{
  "event":   "<em><?php esc_html_e( 'event_name', 'datalayer-forms' ); ?></em>",
  "form_id": <em>123</em>,
  "data": {
    "<em><?php esc_html_e( 'nombre_campo', 'datalayer-forms' ); ?></em>": "<em><?php esc_html_e( 'valor', 'datalayer-forms' ); ?></em>",
    <em>…</em>
  }
}</pre>
			</div>

			<form method="post" action="">
				<?php wp_nonce_field( 'dlf_save_default', 'dlf_nonce' ); ?>
				<input type="hidden" name="dlf_save_default" value="1">

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="dlf_event"><?php esc_html_e( 'Nombre del evento', 'datalayer-forms' ); ?></label>
						</th>
						<td>
							<input type="text"
							       id="dlf_event"
							       name="dlf_default[event]"
							       value="<?php echo esc_attr( $default['event'] ); ?>"
							       class="regular-text"
							       placeholder="form_submission">
							<p class="description">
								<?php esc_html_e( 'Valor del campo "event" en el push. Ejemplo: form_submission, contact_form…', 'datalayer-forms' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Guardar configuración predeterminada', 'datalayer-forms' ) ); ?>
			</form>
		</div>
		<?php
	}

	private function process_save_default(): void {
		$raw = $_POST['dlf_default'] ?? [];
		if ( ! is_array( $raw ) ) {
			return;
		}
		Settings::get_instance()->save_default( $raw );
		add_settings_error( 'dlf', 'saved', __( 'Configuración predeterminada guardada.', 'datalayer-forms' ), 'success' );
		settings_errors( 'dlf' );
	}

	// ── Tab: Listado de formularios ──────────────────────────────────────────

	private function render_tab_forms(): void {
		$forms       = WPForms_Integration::get_forms();
		$settings    = Settings::get_instance();
		$all_configs = $settings->get_all_forms();

		if ( empty( $forms ) ) {
			echo '<div class="notice notice-warning inline"><p>'
				. esc_html__( 'No se encontraron formularios de WPForms. Asegúrate de que el plugin está activo y tienes formularios creados.', 'datalayer-forms' )
				. '</p></div>';
			return;
		}
		?>
		<div class="dlf-card">
			<h2><?php esc_html_e( 'Formularios detectados', 'datalayer-forms' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Configura el push individual de cada formulario. Los que no tengan configuración usarán la predeterminada.', 'datalayer-forms' ); ?>
			</p>

			<table class="wp-list-table widefat fixed striped dlf-forms-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Formulario', 'datalayer-forms' ); ?></th>
						<th><?php esc_html_e( 'ID', 'datalayer-forms' ); ?></th>
						<th><?php esc_html_e( 'Configuración', 'datalayer-forms' ); ?></th>
						<th><?php esc_html_e( 'Acciones', 'datalayer-forms' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $forms as $form_id => $form_title ) :
						$has_config  = isset( $all_configs[ $form_id ] ) && empty( $all_configs[ $form_id ]['use_default'] );
						$badge_class = $has_config ? 'dlf-badge dlf-badge--custom' : 'dlf-badge dlf-badge--default';
						$badge_text  = $has_config
							? __( 'Individual', 'datalayer-forms' )
							: __( 'Predeterminada', 'datalayer-forms' );
						?>
						<tr data-form-id="<?php echo esc_attr( $form_id ); ?>">
							<td><strong><?php echo esc_html( $form_title ); ?></strong></td>
							<td><code><?php echo esc_html( $form_id ); ?></code></td>
							<td><span class="<?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $badge_text ); ?></span></td>
							<td>
								<button type="button"
								        class="button dlf-btn-configure"
								        data-form-id="<?php echo esc_attr( $form_id ); ?>"
								        data-form-title="<?php echo esc_attr( $form_title ); ?>">
									<?php esc_html_e( 'Configurar', 'datalayer-forms' ); ?>
								</button>
								<button type="button"
								        class="button dlf-btn-urls"
								        data-form-id="<?php echo esc_attr( $form_id ); ?>"
								        data-form-title="<?php echo esc_attr( $form_title ); ?>">
									<?php esc_html_e( 'Ver URLs', 'datalayer-forms' ); ?>
								</button>
								<?php if ( $has_config ) : ?>
									<button type="button"
									        class="button dlf-btn-delete"
									        data-form-id="<?php echo esc_attr( $form_id ); ?>">
										<?php esc_html_e( 'Restablecer', 'datalayer-forms' ); ?>
									</button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	// ── Modal de configuración / URLs ────────────────────────────────────────

	private function render_form_modal(): void {
		?>
		<!-- Modal configuración individual -->
		<div id="dlf-modal" class="dlf-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="dlf-modal-title">
			<div class="dlf-modal__overlay"></div>
			<div class="dlf-modal__content">
				<button type="button" class="dlf-modal__close" aria-label="<?php esc_attr_e( 'Cerrar', 'datalayer-forms' ); ?>">&times;</button>
				<div id="dlf-modal-body"><!-- contenido dinámico --></div>
			</div>
		</div>

		<!-- Template: configuración de formulario (JS lo clona) -->
		<script type="text/html" id="tmpl-dlf-form-config">
		<h2 id="dlf-modal-title"><?php esc_html_e( 'Configurar', 'datalayer-forms' ); ?>: <span class="dlf-form-name"></span></h2>

		<div class="dlf-section">
			<label>
				<input type="checkbox" id="dlf-use-default" name="use_default" value="1">
				<?php esc_html_e( 'Usar configuración predeterminada (ignorar ajustes individuales)', 'datalayer-forms' ); ?>
			</label>
		</div>

		<div id="dlf-individual-config">
			<div class="dlf-section">
				<label for="dlf-event-name"><strong><?php esc_html_e( 'Nombre del evento', 'datalayer-forms' ); ?></strong></label>
				<input type="text" id="dlf-event-name" name="event" class="regular-text"
				       placeholder="<?php esc_attr_e( 'Dejar vacío para usar el predeterminado', 'datalayer-forms' ); ?>">
			</div>

			<div class="dlf-section">
				<h3><?php esc_html_e( 'Campos', 'datalayer-forms' ); ?></h3>
				<p class="description">
					<?php esc_html_e( 'Selecciona qué campos incluir en el push y personaliza sus etiquetas.', 'datalayer-forms' ); ?>
				</p>
				<table class="widefat dlf-fields-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Incluir', 'datalayer-forms' ); ?></th>
							<th><?php esc_html_e( 'Campo (etiqueta original)', 'datalayer-forms' ); ?></th>
							<th><?php esc_html_e( 'Clave en dataLayer', 'datalayer-forms' ); ?></th>
							<th><?php esc_html_e( 'Tipo', 'datalayer-forms' ); ?></th>
						</tr>
					</thead>
					<tbody id="dlf-fields-body">
						<tr><td colspan="4"><?php esc_html_e( 'Cargando campos…', 'datalayer-forms' ); ?></td></tr>
					</tbody>
				</table>
			</div>

			<div class="dlf-section">
				<h3><?php esc_html_e( 'Vista previa del push', 'datalayer-forms' ); ?></h3>
				<pre id="dlf-push-preview" class="dlf-code-preview"></pre>
			</div>
		</div>

		<div class="dlf-modal__footer">
			<button type="button" class="button button-primary" id="dlf-btn-save"><?php esc_html_e( 'Guardar', 'datalayer-forms' ); ?></button>
			<span class="dlf-save-status"></span>
		</div>
		</script>

		<!-- Template: listado de URLs -->
		<script type="text/html" id="tmpl-dlf-urls">
		<h2><?php esc_html_e( 'URLs donde aparece', 'datalayer-forms' ); ?>: <span class="dlf-form-name"></span></h2>
		<div id="dlf-urls-body"></div>
		</script>
		<?php
	}

	// ── AJAX handlers ────────────────────────────────────────────────────────

	/** Devuelve los campos de un formulario + la config guardada. */
	public function ajax_get_form_fields(): void {
		check_ajax_referer( 'dlf_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized', 403 );
		}

		$form_id = absint( $_POST['form_id'] ?? 0 );
		if ( ! $form_id ) {
			wp_send_json_error( 'Invalid form ID' );
		}

		$fields      = WPForms_Integration::get_form_fields( $form_id );
		$form_config = Settings::get_instance()->get_form( $form_id );

		wp_send_json_success( [
			'fields'      => $fields,
			'form_config' => $form_config,
		] );
	}

	/** Guarda la configuración individual de un formulario. */
	public function ajax_save_form(): void {
		check_ajax_referer( 'dlf_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized', 403 );
		}

		$form_id = absint( $_POST['form_id'] ?? 0 );
		$raw     = $_POST['config'] ?? [];

		if ( ! $form_id ) {
			wp_send_json_error( 'Invalid form ID' );
		}

		// Decodifica si viene como JSON string (fetch API)
		if ( is_string( $raw ) ) {
			$raw = json_decode( wp_unslash( $raw ), true ) ?? [];
		}

		Settings::get_instance()->save_form( $form_id, $raw );
		wp_send_json_success( [ 'message' => __( '¡Guardado!', 'datalayer-forms' ) ] );
	}

	/** Elimina la configuración individual de un formulario. */
	public function ajax_delete_form(): void {
		check_ajax_referer( 'dlf_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized', 403 );
		}

		$form_id = absint( $_POST['form_id'] ?? 0 );
		if ( ! $form_id ) {
			wp_send_json_error( 'Invalid form ID' );
		}

		Settings::get_instance()->delete_form( $form_id );
		wp_send_json_success();
	}

	/** Devuelve las URLs donde aparece un formulario. */
	public function ajax_get_urls(): void {
		check_ajax_referer( 'dlf_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized', 403 );
		}

		$form_id = absint( $_POST['form_id'] ?? 0 );
		if ( ! $form_id ) {
			wp_send_json_error( 'Invalid form ID' );
		}

		$urls = Url_Tracker::get_urls( $form_id, 'wpforms' );
		wp_send_json_success( [ 'urls' => $urls ] );
	}
}
