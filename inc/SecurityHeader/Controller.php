<?php

declare(strict_types=1);

namespace SFX\SecurityHeader;


class Controller
{

    /**
     * Initialize the controller by registering all hooks
     */
    public function __construct()
    {
        Settings::register();
        AdminPage::register();
        AssetManager::register();
        
        // Method 1: For WordPress-generated pages and redirects
        add_filter('wp_headers', [self::class, 'filter_wp_headers']);
        
        // Method 2: Early header sending - fires as soon as WordPress determines the request
        add_action('send_headers', [self::class, 'send_security_headers'], 1);
        
        // Method 3: Fallback for frontend pages (template_redirect)
        add_action('template_redirect', [self::class, 'send_security_headers'], 1);

        // Origin proof for the theme's own checks of the server block (D18)
        add_action('send_headers', [Origin::class, 'echo_header'], 1);
    }

    /**
     * Send security headers directly via header() function.
     * Uses multiple hooks to ensure headers are sent regardless of caching or request type.
     */
    public static function send_security_headers(): void
    {
        // Don't send headers if already sent by PHP
        if (headers_sent()) {
            return;
        }
        
        // Prevent duplicate header sending
        static $headers_sent = false;
        if ($headers_sent) {
            return;
        }
        $headers_sent = true;
        
        $headers = self::build_headers_array();
        
        foreach ($headers as $name => $value) {
            if (!empty($value)) {
                header($name . ': ' . $value, true);
            }
        }
    }

    /**
     * The visitor's headers (HeaderSet, shared with the server block), minus
     * the CSP for a user working in the Bricks builder.
     */
    private static function build_headers_array(): array
    {
        $headers = HeaderSet::visitor();
        if (self::is_bricks_builder()) {
            unset($headers['Content-Security-Policy'], $headers['Content-Security-Policy-Report-Only']);
        }

        return $headers;
    }

    /**
     * Filter for wp_headers (backward compatibility)
     */
    public static function filter_wp_headers(array $headers): array
    {
        return array_merge($headers, self::build_headers_array());
    }

    /** The builder param alone is a URL anyone can type; only a user allowed to use the builder skips the CSP. */
    private static function is_bricks_builder(): bool
    {
        return function_exists('bricks_is_builder') && bricks_is_builder()
            && class_exists('\\Bricks\\Capabilities') && \Bricks\Capabilities::current_user_can_use_builder();
    }

    public static function get_feature_config(): array
    {
        return [
            'class' => self::class,
            'menu_slug' => AdminPage::$menu_slug,
            'page_title' => AdminPage::$page_title,
            'description' => AdminPage::$description,
            'activation_option_name' => 'sfx_general_options',
            'activation_option_key' => 'enable_security_header',
            'option_value' => true,
            'hook' => null,
            'error' => 'Missing SecurityHeaderController class in theme',
        ];
    }
}
