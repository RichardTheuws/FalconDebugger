<?php
/**
 * Graceful WPML integration.
 * All calls degrade gracefully when WPML is not active.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Falcon_WPML {

    public function __construct() {
        // No hooks needed — static helper methods.
    }

    /**
     * Check if WPML is active.
     */
    public static function is_active(): bool {
        return defined( 'ICL_SITEPRESS_VERSION' );
    }

    /**
     * Get language data from WPML.
     */
    public static function get_data(): array {
        if ( ! self::is_active() ) {
            return [
                'locale'            => get_locale(),
                'language'          => '',
                'translation_group' => '',
                'plugin'            => 'none',
            ];
        }

        $language = apply_filters( 'wpml_current_language', '' );

        // Get locale from WPML.
        $locale = get_locale();
        $languages = apply_filters( 'wpml_active_languages', [] );
        if ( isset( $languages[ $language ]['default_locale'] ) ) {
            $locale = $languages[ $language ]['default_locale'];
        }

        return [
            'locale'            => $locale,
            'language'          => $language ?: '',
            'translation_group' => '',
            'plugin'            => 'wpml',
        ];
    }

    /**
     * Get WPML translation group ID (trid) for a post.
     */
    public static function get_trid( int $post_id, string $post_type = 'post' ): string {
        if ( ! self::is_active() ) {
            return '';
        }

        $trid = apply_filters( 'wpml_element_trid', null, $post_id, 'post_' . $post_type );

        return $trid ? (string) $trid : '';
    }
}
