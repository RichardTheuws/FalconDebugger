<?php
/**
 * Graceful Polylang integration.
 * All calls degrade gracefully when Polylang is not active.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Falcon_Polylang {

    public function __construct() {
        // No hooks needed — static helper methods.
    }

    /**
     * Check if Polylang is active.
     */
    public static function is_active(): bool {
        return function_exists( 'pll_current_language' );
    }

    /**
     * Get language data from Polylang.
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

        $language = pll_current_language( 'slug' );
        $locale   = pll_current_language( 'locale' );

        // Translation group: Polylang uses pll_get_post_translations.
        $translation_group = '';
        if ( function_exists( 'pll_get_post_translations' ) ) {
            // We don't have a specific post context here, but the language is captured.
            $translation_group = '';
        }

        return [
            'locale'            => $locale ?: get_locale(),
            'language'          => $language ?: '',
            'translation_group' => $translation_group,
            'plugin'            => 'polylang',
        ];
    }

    /**
     * Get translations for a specific post (if applicable).
     */
    public static function get_post_translations( int $post_id ): array {
        if ( ! self::is_active() || ! function_exists( 'pll_get_post_translations' ) ) {
            return [];
        }

        return pll_get_post_translations( $post_id );
    }
}
