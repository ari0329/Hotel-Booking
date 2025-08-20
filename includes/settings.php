<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Exit if plugin path not defined
if (!defined('HBP_PLUGIN_PATH')) {
    error_log('Hotel Booking Plugin: HBP_PLUGIN_PATH not defined in settings.php');
    wp_die('Plugin configuration error: Missing path constant.');
}

/**
 * Class Hotel_Booking_Settings
 * Handles settings for the Hotel Booking Plugin, including support phone number and theme color.
 */
class Hotel_Booking_Settings {
    /**
     * Flag to prevent multiple initialization
     * @var bool
     */
    private static $initialized = false;

    /**
     * Initialize settings
     */
    public static function init() {
        // Prevent multiple initialization
        if (self::$initialized) {
            error_log('Hotel Booking Plugin: Hotel_Booking_Settings already initialized, skipping');
            return;
        }

        // Register settings menu with higher priority
        add_action('admin_menu', array(__CLASS__, 'add_settings_menu'), 30);
        // Register settings fields
        add_action('admin_init', array(__CLASS__, 'register_settings'));
        
        // Mark as initialized
        self::$initialized = true;
        
        // Log initialization
        error_log('Hotel Booking Plugin: Hotel_Booking_Settings initialized');
    }

    /**
     * Add settings submenu under Hotel Booking
     */
    public static function add_settings_menu() {
        $hook = add_submenu_page(
            'hbp-hotels',
            'Hotel Booking Settings',
            'Settings',
            'manage_options',
            'hbp-settings',
            array(__CLASS__, 'render_settings_page')
        );
        // Log menu registration
        error_log('Hotel Booking Plugin: Settings submenu added, hook: ' . $hook);
    }

    /**
     * Register settings and fields
     */
    public static function register_settings() {
        // Register the support phone number setting
        register_setting(
            'hbp_settings_group',
            'hbp_support_phone',
            array(
                'sanitize_callback' => array(__CLASS__, 'sanitize_phone_number'),
                'default' => ''
            )
        );

        // Register the theme color setting
        register_setting(
            'hbp_settings_group',
            'hbp_theme_color',
            array(
                'sanitize_callback' => array(__CLASS__, 'sanitize_theme_color'),
                'default' => '#28a745'
            )
        );

        // Add settings section for general settings
        add_settings_section(
            'hbp_general_settings',
            'General Settings',
            array(__CLASS__, 'settings_section_callback'),
            'hbp-settings'
        );

        // Add settings section for appearance settings
        add_settings_section(
            'hbp_appearance_settings',
            'Appearance Settings',
            array(__CLASS__, 'appearance_section_callback'),
            'hbp-settings'
        );

        // Add support phone number field
        add_settings_field(
            'hbp_support_phone_field',
            'Support Phone Number',
            array(__CLASS__, 'support_phone_field_callback'),
            'hbp-settings',
            'hbp_general_settings'
        );

        // Add theme color field
        add_settings_field(
            'hbp_theme_color_field',
            'Theme Color',
            array(__CLASS__, 'theme_color_field_callback'),
            'hbp-settings',
            'hbp_appearance_settings'
        );

        // Log settings registration
        error_log('Hotel Booking Plugin: Settings registered for hbp_support_phone and hbp_theme_color');
    }

    /**
     * Sanitize phone number input
     *
     * @param string $input The input phone number
     * @return string Sanitized phone number
     */
    public static function sanitize_phone_number($input) {
        $sanitized = preg_replace('/[^0-9+\-\s()]/', '', trim($input));
        
        if (empty($sanitized) || !preg_match('/[0-9]/', $sanitized)) {
            add_settings_error(
                'hbp_support_phone',
                'invalid_phone',
                'Support phone number must contain at least one digit.',
                'error'
            );
            error_log('Hotel Booking Plugin: Invalid support phone number provided - ' . $input);
            return get_option('hbp_support_phone', '');
        }

        $digit_count = strlen(preg_replace('/[^0-9]/', '', $sanitized));
        if ($digit_count < 7) {
            add_settings_error(
                'hbp_support_phone',
                'short_phone',
                'Support phone number is too short (minimum 7 digits).',
                'error'
            );
            error_log('Hotel Booking Plugin: Support phone number too short - ' . $sanitized);
            return get_option('hbp_support_phone', '');
        }

        error_log('Hotel Booking Plugin: Sanitized support phone number - ' . $sanitized);
        return $sanitized;
    }

    /**
     * Sanitize theme color input
     *
     * @param string $input The input color
     * @return string Sanitized color
     */
    public static function sanitize_theme_color($input) {
        $sanitized = sanitize_hex_color(trim($input));
        
        if (empty($sanitized)) {
            add_settings_error(
                'hbp_theme_color',
                'invalid_color',
                'Theme color must be a valid hex color (e.g., #FF0000).',
                'error'
            );
            error_log('Hotel Booking Plugin: Invalid theme color provided - ' . $input);
            return get_option('hbp_theme_color', '#28a745');
        }

        error_log('Hotel Booking Plugin: Sanitized theme color - ' . $sanitized);
        return $sanitized;
    }

    /**
     * General settings section description
     */
    public static function settings_section_callback() {
        echo '<p>Configure general settings for the Hotel Booking Plugin.</p>';
    }

    /**
     * Appearance settings section description
     */
    public static function appearance_section_callback() {
        echo '<p>Customize the appearance settings for the Hotel Booking Plugin.</p>';
    }

    /**
     * Render support phone number field
     */
    public static function support_phone_field_callback() {
        $support_phone = get_option('hbp_support_phone', '');
        ?>
        <input 
            type="text" 
            name="hbp_support_phone" 
            id="hbp_support_phone" 
            value="<?php echo esc_attr($support_phone); ?>" 
            class="regular-text" 
            placeholder="+1-123-456-7890"
        >
        <p class="description">Enter the support phone number for customer inquiries (e.g., +1-123-456-7890).</p>
        <?php
    }

    /**
     * Render theme color field
     */
    public static function theme_color_field_callback() {
        $theme_color = get_option('hbp_theme_color', '#28a745');
        ?>
        <input 
            type="text" 
            name="hbp_theme_color" 
            id="hbp_theme_color" 
            value="<?php echo esc_attr($theme_color); ?>" 
            class="regular-text" 
            placeholder="#FF0000"
        >
        <p class="description">Enter the theme color as a hex value (e.g., #FF0000 for red).</p>
        <?php
    }

    /**
     * Render the settings page
     */
    public static function render_settings_page() {
        if (!current_user_can('manage_options')) {
            error_log('Hotel Booking Plugin: User lacks manage_options capability for settings page');
            wp_die('You do not have sufficient permissions to access this page.');
        }

        error_log('Hotel Booking Plugin: Rendering settings page');
        ?>
        <div class="wrap">
            <h1>Hotel Booking Plugin Settings</h1>
            <style>
                .hbp-settings-wrap { max-width: 800px; margin: 0 auto; }
                .hbp-settings-wrap .form-table th { width: 200px; }
            </style>
            <div class="hbp-settings-wrap">
                <?php settings_errors(); ?>
                <form method="post" action="options.php">
                    <?php
                    settings_fields('hbp_settings_group');
                    do_settings_sections('hbp-settings');
                    submit_button();
                    ?>
                </form>
            </div>
        </div>
        <?php
    }
}

// Initialize settings only once
Hotel_Booking_Settings::init();
?>