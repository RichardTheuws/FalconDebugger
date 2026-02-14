<?php
/**
 * Main plugin singleton — registers all hooks and components.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Falcon_Debugger {

    private static ?Falcon_Debugger $instance = null;

    private Falcon_CPT      $cpt;
    private Falcon_Security  $security;
    private Falcon_REST_API  $rest_api;
    private Falcon_Admin     $admin;
    private Falcon_Widget    $widget;
    private Falcon_Polylang  $polylang;
    private Falcon_WPML      $wpml;

    public static function instance(): Falcon_Debugger {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->cpt      = new Falcon_CPT();
        $this->security  = new Falcon_Security();
        $this->rest_api  = new Falcon_REST_API( $this->security );
        $this->admin     = new Falcon_Admin();
        $this->widget    = new Falcon_Widget();
        $this->polylang  = new Falcon_Polylang();
        $this->wpml      = new Falcon_WPML();
    }

    private function __clone() {}
    public function __wakeup() {
        throw new \Exception( 'Cannot unserialize singleton.' );
    }

    public function get_cpt(): Falcon_CPT {
        return $this->cpt;
    }

    public function get_security(): Falcon_Security {
        return $this->security;
    }

    /**
     * Get language data from whichever multilanguage plugin is active.
     */
    public static function get_language_data(): array {
        if ( Falcon_Polylang::is_active() ) {
            return Falcon_Polylang::get_data();
        }
        if ( Falcon_WPML::is_active() ) {
            return Falcon_WPML::get_data();
        }
        return [
            'locale'            => get_locale(),
            'language'          => '',
            'translation_group' => '',
            'plugin'            => 'none',
        ];
    }
}
