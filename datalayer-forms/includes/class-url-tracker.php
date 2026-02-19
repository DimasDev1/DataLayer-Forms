<?php
/**
 * Busca URLs donde se usa un formulario concreto.
 *
 * @package DLF
 */

namespace DLF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rastrea en qué entradas/páginas aparece cada formulario.
 * Soporta shortcode [wpforms id="X"], bloque Gutenberg wpforms/form-selector
 * y widgets de texto (clase WP_Widget_Text).
 */
class Url_Tracker {

	/**
	 * Devuelve array de URLs donde se usa el formulario indicado.
	 *
	 * @param int    $form_id  ID del formulario.
	 * @param string $provider 'wpforms' | 'cf7' | 'elementor' (de momento sólo wpforms).
	 * @return array<array{url:string, title:string, type:string}>
	 */
	public static function get_urls( int $form_id, string $provider = 'wpforms' ): array {
		global $wpdb;

		$results = [];

		// ── 1. Shortcode en contenido ────────────────────────────────────────
		if ( 'wpforms' === $provider ) {
			$pattern = '%[wpforms id="' . $form_id . '"%';

			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
			$posts = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_title, post_type
					 FROM {$wpdb->posts}
					 WHERE post_status = 'publish'
					   AND post_content LIKE %s",
					$pattern
				)
			);
			// phpcs:enable

			foreach ( $posts as $post ) {
				$results[] = [
					'id'    => (int) $post->ID,
					'url'   => get_permalink( $post->ID ),
					'title' => $post->post_title,
					'type'  => $post->post_type,
				];
			}

			// ── 2. Bloque Gutenberg ──────────────────────────────────────────
			$block_pattern = '%"id":' . $form_id . '%';

			$block_posts = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_title, post_type
					 FROM {$wpdb->posts}
					 WHERE post_status = 'publish'
					   AND post_content LIKE %s
					   AND post_content LIKE %s",
					'%wp:wpforms/form-selector%',
					$block_pattern
				)
			);

			foreach ( $block_posts as $post ) {
				// Evita duplicados
				$ids = array_column( $results, 'id' );
				if ( ! in_array( (int) $post->ID, $ids, true ) ) {
					$results[] = [
						'id'    => (int) $post->ID,
						'url'   => get_permalink( $post->ID ),
						'title' => $post->post_title,
						'type'  => $post->post_type,
					];
				}
			}
		}

		return $results;
	}
}
