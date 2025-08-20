<?php
/*
Plugin Name: Hotel Booking Plugin
Description: A user-friendly plugin for hotel room booking with admin management, hotel list, gallery, and shortcodes for display.
Version: 6.5.7.1
Author: Hallienz
*/

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin path constant
define('HBP_PLUGIN_PATH', plugin_dir_path(__FILE__));

// Include auth file early to ensure Hotel_Booking_Auth is available
if (file_exists(HBP_PLUGIN_PATH . 'includes/auth.php')) {
    require_once HBP_PLUGIN_PATH . 'includes/auth.php';
} else {
    error_log('Hotel Booking Plugin: Failed to include auth.php - File not found');
    wp_die('Required authentication module is missing.');
}
if (file_exists(HBP_PLUGIN_PATH . 'includes/settings.php')) {
    require_once HBP_PLUGIN_PATH . 'includes/settings.php';
} else {
    error_log('Hotel Booking Plugin: Failed to include auth.php - File not found');
    wp_die('Required authentication module is missing.');
}
// Register activation hook
register_activation_hook(__FILE__, 'hbp_activate_plugin');

function hbp_activate_plugin() {
    // Ensure the auth class is loaded
    if (class_exists('Hotel_Booking_Auth')) {
        try {
            Hotel_Booking_Auth::activate_plugin();
        } catch (Exception $e) {
            error_log('Hotel Booking Plugin: Activation failed - ' . $e->getMessage());
            wp_die('Plugin activation failed: ' . esc_html($e->getMessage()));
        }
    } else {
        error_log('Hotel Booking Plugin: Hotel_Booking_Auth class not found during activation');
        wp_die('Required authentication module is missing.');
    }
}

// Ensure tables exist on plugin load
add_action('plugins_loaded', 'hbp_ensure_tables_on_load');

function hbp_ensure_tables_on_load() {
    if (class_exists('Hotel_Booking_Auth')) {
        global $wpdb;
        $table_users = $wpdb->prefix . 'hbp_users';
        
        if ($wpdb->get_var("SHOW TABLES LIKE '{$table_users}'") != $table_users) {
            try {
                Hotel_Booking_Auth::ensure_tables_exist();
            } catch (Exception $e) {
                error_log('Hotel Booking Plugin: Failed to create HBP tables on plugin load: ' . $e->getMessage());
            }
        }
    } else {
        error_log('Hotel Booking Plugin: Hotel_Booking_Auth class not found in hbp_ensure_tables_on_load');
    }
}

class Hotel_Booking_Plugin {
    /**
     * Initialize the plugin
     */
    public static function init() {
        // Register hooks
        add_action('admin_menu', array(__CLASS__, 'admin_menu'));
        add_action('plugins_loaded', array(__CLASS__, 'verify_schema'));
        add_action('admin_init', array(__CLASS__, 'handle_schema_fix'));
        add_action('admin_init', array(__CLASS__, 'handle_toggle_hotel'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
        add_action('wp_ajax_hbp_booking', array(__CLASS__, 'hbp_booking_handler'));
        add_action('wp_ajax_nopriv_hbp_booking', array(__CLASS__, 'hbp_booking_handler'));
        add_action('wp_ajax_hbp_process_woocommerce_payment', array(__CLASS__, 'hbp_process_woocommerce_payment_handler'));
        add_action('wp_ajax_nopriv_hbp_process_woocommerce_payment', array(__CLASS__, 'hbp_process_woocommerce_payment_handler'));
        add_action('wp_ajax_hbp_complete_booking', 'hbp_complete_booking_handler');
        add_action('wp_ajax_nopriv_hbp_complete_booking', 'hbp_complete_booking_handler');
        add_action('woocommerce_before_calculate_totals', array(__CLASS__, 'apply_custom_cart_price'), 10, 1);
        
        // Hook schema error notice if schema verification fails
        if (!self::verify_schema()) {
            add_action('admin_notices', array(__CLASS__, 'schema_error_notice'));
        }

        // Register shortcodes
        add_shortcode('hbp_hotel_grid', array(__CLASS__, 'hotel_grid_shortcode'));
        add_shortcode('hbp_hotel_list', array(__CLASS__, 'hotel_list_shortcode'));
        add_shortcode('hbp_hotel_detail', array(__CLASS__, 'hotel_detail_shortcode'));
        add_shortcode('hbp_hotel_console', array(__CLASS__, 'hotel_console_shortcode'));
        // Add booking history shortcode
        add_shortcode('hbp_booking_history', 'hbp_booking_history_shortcode');

        // Register additional shortcodes
        add_action('init', 'hbp_register_shortcodes');

        function hbp_register_shortcodes() {
            add_shortcode('hbp_register_form', 'hbp_register_form_shortcode');
            add_shortcode('hbp_login_form', 'hbp_login_form_shortcode');
            add_shortcode('hbp_user_dashboard', 'hbp_user_dashboard_shortcode');
        }

        function hbp_register_form_shortcode($atts) {
            ob_start();
            include HBP_PLUGIN_PATH . 'templates/register.php';
            return ob_get_clean();
        }

        function hbp_login_form_shortcode($atts) {
            ob_start();
            include HBP_PLUGIN_PATH . 'templates/login.php';
            return ob_get_clean();
        }

        function hbp_user_dashboard_shortcode($atts) {
            ob_start();
            include HBP_PLUGIN_PATH . 'templates/dashboard.php';
            return ob_get_clean();
        }
    }

    /**
     * Database setup on plugin activation
     */
public static function install() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();

    if (!defined('ABSPATH') || !file_exists(ABSPATH . 'wp-admin/includes/upgrade.php')) {
        error_log('Hotel Booking Plugin: Cannot include upgrade.php during activation');
        wp_die('Required WordPress files are missing.');
    }

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    try {
        // Hotels table
        $table_hotels = $wpdb->prefix . 'hbp_hotels';
        $sql_hotels = "CREATE TABLE $table_hotels (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            thumbnail varchar(255) DEFAULT '' NOT NULL,
            gallery text DEFAULT '' NOT NULL,
            description text,
            status varchar(20) DEFAULT 'active' NOT NULL,
            wc_product_id bigint(20) DEFAULT NULL,
            PRIMARY KEY (id)
        ) $charset_collate;";
        dbDelta($sql_hotels);

        // Floors table
        $table_floors = $wpdb->prefix . 'hbp_floors';
        $sql_floors = "CREATE TABLE $table_floors (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            hotel_id mediumint(9) NOT NULL,
            floor_number mediumint(9) NOT NULL,
            total_rooms mediumint(9) NOT NULL,
            available_rooms mediumint(9) NOT NULL,
            PRIMARY KEY (id),
            INDEX hotel_id (hotel_id)
        ) $charset_collate;";
        dbDelta($sql_floors);

        // Rooms table
        $table_rooms = $wpdb->prefix . 'hbp_rooms';
        $sql_rooms = "CREATE TABLE $table_rooms (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            hotel_id mediumint(9) NOT NULL,
            floor_id mediumint(9) NOT NULL,
            room_number mediumint(9) NOT NULL,
            yearly_price decimal(10,2) NOT NULL,
            monthly_price decimal(10,2) NOT NULL,
            daily_price decimal(10,2) NOT NULL,
            is_available tinyint(1) DEFAULT 1 NOT NULL,
            PRIMARY KEY (id),
            INDEX hotel_id (hotel_id),
            INDEX floor_id (floor_id)
        ) $charset_collate;";
        dbDelta($sql_rooms);

        // Bookings table (renamed to hbp_booking)
        $table_booking = $wpdb->prefix . 'hbp_booking';
        $sql_booking = "CREATE TABLE $table_booking (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            hotel_id mediumint(9) NOT NULL,
            floor_id mediumint(9) NOT NULL,
            room_id mediumint(9) NOT NULL,
            user_id mediumint(9) NOT NULL,
            package_type varchar(20) NOT NULL,
            check_in datetime NOT NULL,
            check_out datetime NOT NULL,
            total_cost decimal(10,2) NOT NULL,
            status varchar(20) DEFAULT 'pending' NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            INDEX hotel_id (hotel_id),
            INDEX floor_id (floor_id),
            INDEX room_id (room_id),
            INDEX user_id (user_id)
        ) $charset_collate;";
        dbDelta($sql_booking);

        // Users table
        $table_users = $wpdb->prefix . 'hbp_users';
        $sql_users = "CREATE TABLE $table_users (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            phone varchar(20) NOT NULL,
            email varchar(255),
            address text,
            password varchar(255) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE (phone)
        ) $charset_collate;";
        dbDelta($sql_users);

        // Sessions table
        $table_sessions = $wpdb->prefix . 'hbp_sessions';
        $sql_sessions = "CREATE TABLE $table_sessions (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            user_id mediumint(9) NOT NULL,
            token varchar(255) NOT NULL,
            expires datetime NOT NULL,
            PRIMARY KEY (id),
            INDEX user_id (user_id)
        ) $charset_collate;";
        dbDelta($sql_sessions);
    } catch (Exception $e) {
        error_log('Hotel Booking Plugin: Database setup failed - ' . $e->getMessage());
        wp_die('Failed to set up database tables: ' . esc_html($e->getMessage()));
    }
}

    /**
     * Verify database schema on plugin load
     */
    public static function verify_schema() {
        global $wpdb;
        $table_hotels = $wpdb->prefix . 'hbp_hotels';
        $table_rooms = $wpdb->prefix . 'hbp_rooms';
        $table_bookings = $wpdb->prefix . 'hbp_bookings';
        $table_users = $wpdb->prefix . 'hbp_users';
        $table_sessions = $wpdb->prefix . 'hbp_sessions';

        $checks = [
            ['table' => $table_hotels, 'column' => 'thumbnail'],
            ['table' => $table_hotels, 'column' => 'gallery'],
            ['table' => $table_rooms, 'column' => 'daily_price'],
            ['table' => $table_bookings, 'column' => 'room_id'],
            ['table' => $table_bookings, 'column' => 'package_type'],
            ['table' => $table_bookings, 'column' => 'check_in'],
            ['table' => $table_bookings, 'column' => 'check_out'],
            ['table' => $table_bookings, 'column' => 'total_cost'],
            ['table' => $table_hotels, 'column' => 'status'],
            ['table' => $table_users, 'column' => 'phone'],
            ['table' => $table_sessions, 'column' => 'token']
        ];

        foreach ($checks as $check) {
            $columns = $wpdb->get_results($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $check['table'], $check['column']));
            if (empty($columns)) {
                add_action('admin_notices', function() use ($check) {
                    echo '<div class="error"><p>Database schema error: Column ' . esc_html($check['column']) . ' missing in table ' . esc_html($check['table']) . '</p></div>';
                });
                return false;
            }
        }
        return true;
    }

    /**
     * Admin notice for schema issues
     */
    public static function schema_error_notice() {
        ?>
        <div class="notice notice-error is-dismissible">
            <p><strong>Hotel Booking Plugin Error:</strong> The database is missing required columns. Please <a href="<?php echo admin_url('admin.php?page=hbp-hotels&hbp_fix_schema=1'); ?>">click here to fix the database schema</a>.</p>
        </div>
        <?php
    }

    /**
     * Handle schema fix action
     */
    public static function handle_schema_fix() {
        if (isset($_GET['hbp_fix_schema']) && check_admin_referer('hbp_fix_schema') && current_user_can('manage_options')) {
            global $wpdb;
            $table_hotels = $wpdb->prefix . 'hbp_hotels';
            $table_rooms = $wpdb->prefix . 'hbp_rooms';
            $table_bookings = $wpdb->prefix . 'hbp_bookings';
            $table_users = $wpdb->prefix . 'hbp_users';
            $table_sessions = $wpdb->prefix . 'hbp_sessions';

            try {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';

                // Fix users table
                $sql_users = "CREATE TABLE $table_users (
                    id mediumint(9) NOT NULL AUTO_INCREMENT,
                    name varchar(255) NOT NULL,
                    phone varchar(20) NOT NULL,
                    email varchar(255),
                    address text,
                    password varchar(255) NOT NULL,
                    created_at datetime DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    UNIQUE (phone)
                ) $wpdb->get_charset_collate();";
                dbDelta($sql_users);

                // Fix sessions table
                $sql_sessions = "CREATE TABLE $table_sessions (
                    id mediumint(9) NOT NULL AUTO_INCREMENT,
                    user_id mediumint(9) NOT NULL,
                    token varchar(255) NOT NULL,
                    expires datetime NOT NULL,
                    PRIMARY KEY (id)
                ) $wpdb->get_charset_collate();";
                dbDelta($sql_sessions);

                if (!get_settings_errors('hbp_schema_fix')) {
                    add_settings_error('hbp_schema_fix', 'schema_fix_success', 'Database schema fixed successfully!', 'updated');
                }
            } catch (Exception $e) {
                error_log('Hotel Booking Plugin: Failed to fix schema - ' . $e->getMessage());
                add_settings_error('hbp_schema_fix', 'schema_fix_failed', 'Failed to fix database schema: ' . $e->getMessage(), 'error');
            }

            wp_safe_redirect(admin_url('admin.php?page=hbp-hotels'));
            exit;
        }
    }

       




/**
 * Admin page for managing hotels (modified to sync rooms to WooCommerce products)
 */
public static function admin_page() {
    global $wpdb;
    $table_hotels = $wpdb->prefix . 'hbp_hotels';
    $table_floors = $wpdb->prefix . 'hbp_floors';
    $table_rooms = $wpdb->prefix . 'hbp_rooms';
    $error = '';
    $success = '';
    $hotel_id = isset($_GET['hotel_id']) ? intval($_GET['hotel_id']) : 0;
    $hotel = null;
    $floors = [];
    $rooms = [];

    // Verify required columns
    $thumbnail_column_exists = $wpdb->get_results("SHOW COLUMNS FROM $table_hotels LIKE 'thumbnail'");
    $gallery_column_exists = $wpdb->get_results("SHOW COLUMNS FROM $table_hotels LIKE 'gallery'");
    $price_columns_exist = $wpdb->get_results("SHOW COLUMNS FROM $table_rooms LIKE 'yearly_price'")
        && $wpdb->get_results("SHOW COLUMNS FROM $table_rooms LIKE 'monthly_price'")
        && $wpdb->get_results("SHOW COLUMNS FROM $table_rooms LIKE 'daily_price'");

    // Load existing hotel data for editing
    if ($hotel_id) {
        $hotel = $wpdb->get_row($wpdb->prepare(
            "SELECT id, name, description, thumbnail, gallery
             FROM $table_hotels
             WHERE id = %d",
            $hotel_id
        ));
        if (!$hotel) {
            $error = 'Hotel not found.';
            error_log('Hotel Booking Plugin: Hotel ID ' . $hotel_id . ' not found in admin_page');
        } else {
            $floors = $wpdb->get_results($wpdb->prepare(
                "SELECT id, floor_number, total_rooms, available_rooms
                 FROM $table_floors
                 WHERE hotel_id = %d
                 ORDER BY floor_number",
                $hotel_id
            ));
            $rooms = $wpdb->get_results($wpdb->prepare(
                "SELECT id, floor_id, room_number, yearly_price, monthly_price, daily_price, is_available
                 FROM $table_rooms
                 WHERE hotel_id = %d
                 ORDER BY floor_id, room_number",
                $hotel_id
            ));
        }
    }

    // Handle form submissions
    if (isset($_POST['hbp_submit_hotel']) && check_admin_referer('hbp_add_hotel') && empty($error)) {
        // Verify user permissions
        if (!current_user_can('manage_options')) {
            $error = 'Insufficient permissions to add or update hotels.';
            error_log('Hotel Booking Plugin: User lacks manage_options capability for hotel submission');
        } else {
            $hotel_id = isset($_POST['hotel_id']) ? intval($_POST['hotel_id']) : 0;
            $hotel_name = sanitize_text_field($_POST['hotel_name'] ?? '');
            $floor_count = max(1, intval($_POST['floor_count'] ?? 1));
            $description = wp_kses_post($_POST['hotel_description'] ?? '');
            $thumbnail = '';
            $gallery = '';

            // Handle thumbnail upload
            if (!empty($_FILES['hotel_thumbnail']['name']) && $_FILES['hotel_thumbnail']['error'] === UPLOAD_ERR_OK) {
                if (!$thumbnail_column_exists) {
                    $error = 'Cannot save thumbnail: thumbnail column is missing in the database.';
                } else {
                    $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
                    $max_size = 5 * 1024 * 1024; // 5MB
                    $file = $_FILES['hotel_thumbnail'];
                    if (!in_array($file['type'], $allowed_types)) {
                        $error = 'Invalid thumbnail file type. Allowed types: JPEG, PNG, GIF.';
                    } elseif ($file['size'] > $max_size) {
                        $error = 'Thumbnail file too large. Max size: 5MB.';
                    } else {
                        try {
                            require_once ABSPATH . 'wp-admin/includes/file.php';
                            $upload = wp_handle_upload($file, ['test_form' => false]);
                            if (isset($upload['error'])) {
                                $error = 'Thumbnail upload failed: ' . $upload['error'];
                                error_log('Hotel Booking Plugin: Thumbnail upload error - ' . $upload['error']);
                            } else {
                                $thumbnail = $upload['url'];
                            }
                        } catch (Exception $e) {
                            $error = 'Thumbnail upload failed: ' . $e->getMessage();
                            error_log('Hotel Booking Plugin: Thumbnail upload exception - ' . $e->getMessage());
                        }
                    }
                }
            } elseif ($hotel_id && $thumbnail_column_exists) {
                $existing = $wpdb->get_row($wpdb->prepare("SELECT thumbnail FROM $table_hotels WHERE id = %d", $hotel_id));
                $thumbnail = $existing ? ($existing->thumbnail ?? '') : '';
            }

            // Handle gallery from media library
            if (!empty($_POST['hotel_gallery_ids']) && $gallery_column_exists) {
                $gallery_ids = array_map('intval', explode(',', $_POST['hotel_gallery_ids']));
                $gallery_urls = [];
                foreach ($gallery_ids as $id) {
                    $url = wp_get_attachment_url($id);
                    if ($url) {
                        $gallery_urls[] = $url;
                    }
                }
                $gallery = implode(',', $gallery_urls);
            } elseif ($hotel_id && $gallery_column_exists) {
                $existing = $wpdb->get_row($wpdb->prepare("SELECT gallery FROM $table_hotels WHERE id = %d", $hotel_id));
                $gallery = $existing ? ($existing->gallery ?? '') : '';
            }

            // Validate inputs
            if (empty($hotel_name)) {
                $error = 'Hotel name is required.';
            } elseif ($floor_count < 1) {
                $error = 'At least one floor is required.';
            } elseif (!$thumbnail_column_exists && !empty($thumbnail)) {
                $error = 'Cannot save thumbnail: thumbnail column is missing in the database.';
            } elseif (!$gallery_column_exists && !empty($gallery)) {
                $error = 'Cannot save gallery: gallery column is missing in the database.';
            } elseif (!$price_columns_exist) {
                $error = 'Cannot save prices: price columns are missing in the database.';
            } else {
                // Prepare floor and room data
                $floor_data = [];
                for ($i = 1; $i <= $floor_count; $i++) {
                    $rooms = isset($_POST["rooms_$i"]) ? max(1, intval($_POST["rooms_$i"])) : 1;
                    $room_data = [];
                    for ($j = 1; $j <= $rooms; $j++) {
                        $yearly_price = isset($_POST["yearly_price_{$i}_{$j}"]) ? max(0, floatval($_POST["yearly_price_{$i}_{$j}"])) : 0;
                        $monthly_price = isset($_POST["monthly_price_{$i}_{$j}"]) ? max(0, floatval($_POST["monthly_price_{$i}_{$j}"])) : 0;
                        $daily_price = isset($_POST["daily_price_{$i}_{$j}"]) ? max(0, floatval($_POST["daily_price_{$i}_{$j}"])) : 0;
                        $room_data[] = [
                            'room_number' => $j,
                            'yearly_price' => $yearly_price,
                            'monthly_price' => $monthly_price,
                            'daily_price' => $daily_price
                        ];
                    }
                    $floor_data[] = [
                        'rooms' => $rooms,
                        'room_data' => $room_data
                    ];
                }

                // Prepare hotel data
                $hotel_data = [
                    'name' => $hotel_name,
                    'description' => $description
                ];
                $hotel_format = ['%s', '%s'];
                if ($thumbnail_column_exists) {
                    $hotel_data['thumbnail'] = $thumbnail;
                    $hotel_format[] = '%s';
                }
                if ($gallery_column_exists) {
                    $hotel_data['gallery'] = $gallery;
                    $hotel_format[] = '%s';
                }

                try {
                    if ($hotel_id) {
                        // Update existing hotel
                        $result = $wpdb->update(
                            $table_hotels,
                            $hotel_data,
                            ['id' => $hotel_id],
                            $hotel_format,
                            ['%d']
                        );
                        if ($result === false) {
                            $error = 'Failed to update hotel: ' . $wpdb->last_error;
                            error_log('Hotel Booking Plugin: Failed to update hotel ID ' . $hotel_id . ' - ' . $wpdb->last_error);
                        } else {
                            // Delete existing floors and rooms
                            $wpdb->delete($table_rooms, ['hotel_id' => $hotel_id], ['%d']);
                            $wpdb->delete($table_floors, ['hotel_id' => $hotel_id], ['%d']);
                            foreach ($floor_data as $i => $data) {
                                // Insert floor
                                $wpdb->insert($table_floors, [
                                    'hotel_id' => $hotel_id,
                                    'floor_number' => $i + 1,
                                    'total_rooms' => $data['rooms'],
                                    'available_rooms' => $data['rooms']
                                ], ['%d', '%d', '%d', '%d']);
                                $floor_id = $wpdb->insert_id;
                                if ($wpdb->last_error) {
                                    $error = 'Failed to insert floor data: ' . $wpdb->last_error;
                                    error_log('Hotel Booking Plugin: Failed to insert floor data for hotel ID ' . $hotel_id . ' - ' . $wpdb->last_error);
                                    break;
                                }
                                // Insert rooms
                                foreach ($data['room_data'] as $room) {
                                    $wpdb->insert($table_rooms, [
                                        'hotel_id' => $hotel_id,
                                        'floor_id' => $floor_id,
                                        'room_number' => $room['room_number'],
                                        'yearly_price' => $room['yearly_price'],
                                        'monthly_price' => $room['monthly_price'],
                                        'daily_price' => $room['daily_price'],
                                        'is_available' => 1
                                    ], ['%d', '%d', '%d', '%f', '%f', '%f', '%d']);
                                    if ($wpdb->last_error) {
                                        $error = 'Failed to insert room data: ' . $wpdb->last_error;
                                        error_log('Hotel Booking Plugin: Failed to insert room data for floor ID ' . $floor_id . ' - ' . $wpdb->last_error);
                                        break 2;
                                    }
                                }
                            }
                            if (!$error) {
                                // Sync hotel to WooCommerce
                                if (class_exists('WooCommerce') && class_exists('WC_Product_Simple')) {
                                    $product_id = self::sync_hotel_to_wc_product($hotel_id);
                                    if (!$product_id) {
                                        $error = 'Failed to sync hotel to WooCommerce product.';
                                        error_log('Hotel Booking Plugin: Failed to sync hotel ID ' . $hotel_id . ' to WooCommerce product');
                                    } else {
                                        $success = 'Hotel updated successfully!';
                                    }
                                } else {
                                    $success = 'Hotel updated successfully without WooCommerce sync (WooCommerce not active).';
                                    error_log('Hotel Booking Plugin: WooCommerce not active for hotel ID ' . $hotel_id);
                                }
                            }
                        }
                    } else {
                        // Insert new hotel
                        $result = $wpdb->insert(
                            $table_hotels,
                            $hotel_data,
                            $hotel_format
                        );
                        if ($result === false) {
                            $error = 'Failed to add hotel: ' . $wpdb->last_error;
                            error_log('Hotel Booking Plugin: Failed to add hotel - ' . $wpdb->last_error);
                        } else {
                            $hotel_id = $wpdb->insert_id;
                            foreach ($floor_data as $i => $data) {
                                // Insert floor
                                $wpdb->insert($table_floors, [
                                    'hotel_id' => $hotel_id,
                                    'floor_number' => $i + 1,
                                    'total_rooms' => $data['rooms'],
                                    'available_rooms' => $data['rooms']
                                ], ['%d', '%d', '%d', '%d']);
                                $floor_id = $wpdb->insert_id;
                                if ($wpdb->last_error) {
                                    $error = 'Failed to insert floor data: ' . $wpdb->last_error;
                                    error_log('Hotel Booking Plugin: Failed to insert floor data for new hotel ID ' . $hotel_id . ' - ' . $wpdb->last_error);
                                    break;
                                }
                                // Insert rooms
                                foreach ($data['room_data'] as $room) {
                                    $wpdb->insert($table_rooms, [
                                        'hotel_id' => $hotel_id,
                                        'floor_id' => $floor_id,
                                        'room_number' => $room['room_number'],
                                        'yearly_price' => $room['yearly_price'],
                                        'monthly_price' => $room['monthly_price'],
                                        'daily_price' => $room['daily_price'],
                                        'is_available' => 1
                                    ], ['%d', '%d', '%d', '%f', '%f', '%f', '%d']);
                                    if ($wpdb->last_error) {
                                        $error = 'Failed to insert room data: ' . $wpdb->last_error;
                                        error_log('Hotel Booking Plugin: Failed to insert room data for floor ID ' . $floor_id . ' - ' . $wpdb->last_error);
                                        break 2;
                                    }
                                }
                            }
                            if (!$error) {
                                // Sync hotel to WooCommerce
                                if (class_exists('WooCommerce') && class_exists('WC_Product_Simple')) {
                                    $product_id = self::sync_hotel_to_wc_product($hotel_id);
                                    if (!$product_id) {
                                        $error = 'Failed to sync hotel to WooCommerce product.';
                                        error_log('Hotel Booking Plugin: Failed to sync hotel ID ' . $hotel_id . ' to WooCommerce product');
                                    } else {
                                        $success = 'Hotel added successfully!';
                                        // Create or update a new page with the hotel detail shortcode
                                        $page_title = sanitize_text_field($hotel_name);
                                        $page_content = '[hbp_hotel_detail hotel_id="' . $hotel_id . '"]';
                                        $page_slug = sanitize_title($hotel_name);
                                        $page_data = [
                                            'post_title'    => $page_title,
                                            'post_content'  => $page_content,
                                            'post_status'   => 'publish',
                                            'post_type'     => 'page',
                                            'post_name'     => $page_slug,
                                            'post_author'   => get_current_user_id(),
                                        ];

                                        // Check if a page with the same slug already exists
                                        $existing_page = get_page_by_path($page_slug, OBJECT, 'page');
                                        if ($existing_page) {
                                            // Update existing page
                                            $page_data['ID'] = $existing_page->ID;
                                            $page_id = wp_update_post($page_data);
                                            if (is_wp_error($page_id)) {
                                                $error = 'Failed to update hotel detail page: ' . $page_id->get_error_message();
                                                error_log('Hotel Booking Plugin: Failed to update page for hotel ID ' . $hotel_id . ' - ' . $page_id->get_error_message());
                                            } else {
                                                $success .= ' Hotel detail page updated successfully at ' . get_permalink($page_id) . '!';
                                                error_log('Hotel Booking Plugin: Updated page ID ' . $page_id . ' for hotel ID ' . $hotel_id);
                                            }
                                        } else {
                                            // Create new page
                                            $page_id = wp_insert_post($page_data);
                                            if (is_wp_error($page_id)) {
                                                $error = 'Failed to create hotel detail page: ' . $page_id->get_error_message();
                                                error_log('Hotel Booking Plugin: Failed to create page for hotel ID ' . $hotel_id . ' - ' . $page_id->get_error_message());
                                            } else {
                                                $success .= ' Hotel detail page created successfully at ' . get_permalink($page_id) . '!';
                                                error_log('Hotel Booking Plugin: Created page ID ' . $page_id . ' for hotel ID ' . $hotel_id);
                                            }
                                        }
                                    }
                                } else {
                                    $success = 'Hotel added successfully without WooCommerce sync (WooCommerce not active).';
                                    error_log('Hotel Booking Plugin: WooCommerce not active for hotel ID ' . $hotel_id);
                                }
                            }
                        }
                    }
                } catch (Exception $e) {
                    $error = 'Failed to process hotel data: ' . $e->getMessage();
                    error_log('Hotel Booking Plugin: Exception in admin_page - ' . $e->getMessage());
                }
            }
        }
    }

    // Display admin page
    ?>
    <div class="wrap">
        <h1><?php echo $hotel_id ? 'Edit Hotel' : 'Add New Hotel'; ?></h1>
        <?php if ($error): ?>
            <div class="error notice"><p><?php echo esc_html($error); ?></p></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="updated notice"><p><?php echo esc_html($success); ?></p></div>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data">
            <?php wp_nonce_field('hbp_add_hotel'); ?>
            <input type="hidden" name="hbp_submit_hotel" value="1">
            <?php if ($hotel_id): ?>
                <input type="hidden" name="hotel_id" value="<?php echo esc_attr($hotel_id); ?>">
            <?php endif; ?>
            <table class="form-table">
                <tr>
                    <th><label for="hotel_name">Hotel Name</label></th>
                    <td><input type="text" name="hotel_name" id="hotel_name" value="<?php echo esc_attr($hotel ? $hotel->name : ''); ?>" class="regular-text" required></td>
                </tr>
                <tr>
                    <th><label for="hotel_description">Description</label></th>
                    <td>
                        <?php
                        $content = $hotel ? $hotel->description : '';
                        wp_editor($content, 'hotel_description', ['textarea_name' => 'hotel_description', 'editor_height' => 200]);
                        ?>
                    </td>
                </tr>
                <?php if ($thumbnail_column_exists): ?>
                <tr>
                    <th><label for="hotel_thumbnail">Thumbnail</label></th>
                    <td>
                        <input type="file" name="hotel_thumbnail" id="hotel_thumbnail" accept="image/jpeg,image/png,image/gif">
                        <?php if ($hotel && $hotel->thumbnail): ?>
                            <p><img src="<?php echo esc_url($hotel->thumbnail); ?>" style="max-width: 200px;"></p>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endif; ?>
                <?php if ($gallery_column_exists): ?>
                <tr>
                    <th><label for="hotel_gallery_ids">Gallery Images</label></th>
                    <td>
                        <input type="hidden" name="hotel_gallery_ids" id="hotel_gallery_ids" value="<?php echo esc_attr($hotel && $hotel->gallery ? implode(',', array_map('attachment_url_to_postid', explode(',', $hotel->gallery))) : ''); ?>">
                        <button type="button" class="button" id="hbp_upload_gallery">Select Gallery Images</button>
                        <div id="hbp_gallery_preview">
                            <?php if ($hotel && $hotel->gallery): ?>
                                <?php foreach (explode(',', $hotel->gallery) as $url): ?>
                                    <img src="<?php echo esc_url($url); ?>" style="max-width: 100px; margin: 5px;">
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th><label for="floor_count">Number of Floors</label></th>
                    <td><input type="number" name="floor_count" id="floor_count" value="<?php echo esc_attr(count($floors) ?: 1); ?>" min="1" class="small-text"></td>
                </tr>
            </table>
            <div id="hbp_floor_container">
                <?php
                if ($floors) {
                    foreach ($floors as $index => $floor) {
                        $floor_rooms = array_filter($rooms, function($room) use ($floor) {
                            return $room->floor_id == $floor->id;
                        });
                        ?>
                        <div class="hbp_floor_section">
                            <h3>Floor <?php echo esc_html($floor->floor_number); ?></h3>
                            <p>
                                <label>Number of Rooms</label>
                                <input type="number" name="rooms_<?php echo esc_attr($floor->floor_number); ?>" value="<?php echo esc_attr($floor->total_rooms); ?>" min="1" class="small-text">
                            </p>
                            <?php foreach ($floor_rooms as $room): ?>
                                <div class="hbp_room_section">
                                    <h4>Room <?php echo esc_html($room->room_number); ?></h4>
                                    <p>
                                        <label>Yearly Price</label>
                                        <input type="number" step="0.01" name="yearly_price_<?php echo esc_attr($floor->floor_number); ?>_<?php echo esc_attr($room->room_number); ?>" value="<?php echo esc_attr($room->yearly_price); ?>" min="0" class="small-text">
                                    </p>
                                    <p>
                                        <label>Monthly Price</label>
                                        <input type="number" step="0.01" name="monthly_price_<?php echo esc_attr($floor->floor_number); ?>_<?php echo esc_attr($room->room_number); ?>" value="<?php echo esc_attr($room->monthly_price); ?>" min="0" class="small-text">
                                    </p>
                                    <p>
                                        <label>Daily Price</label>
                                        <input type="number" step="0.01" name="daily_price_<?php echo esc_attr($floor->floor_number); ?>_<?php echo esc_attr($room->room_number); ?>" value="<?php echo esc_attr($room->daily_price); ?>" min="0" class="small-text">
                                    </p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php
                    }
                } else {
                    ?>
                    <div class="hbp_floor_section">
                        <h3>Floor 1</h3>
                        <p>
                            <label>Number of Rooms</label>
                            <input type="number" name="rooms_1" value="1" min="1" class="small-text">
                        </p>
                        <div class="hbp_room_section">
                            <h4>Room 1</h4>
                            <p>
                                <label>Yearly Price</label>
                                <input type="number" step="0.01" name="yearly_price_1_1" value="0" min="0" class="small-text">
                            </p>
                            <p>
                                <label>Monthly Price</label>
                                <input type="number" step="0.01" name="monthly_price_1_1" value="0" min="0" class="small-text">
                            </p>
                            <p>
                                <label>Daily Price</label>
                                <input type="number" step="0.01" name="daily_price_1_1" value="0" min="0" class="small-text">
                            </p>
                        </div>
                    </div>
                    <?php
                }
                ?>
            </div>
            <p class="submit">
                <input type="submit" class="button-primary" value="<?php echo $hotel_id ? 'Update Hotel' : 'Add Hotel'; ?>">
            </p>
        </form>
    </div>
    <script>
    jQuery(document).ready(function($) {
        $('#floor_count').on('change', function() {
            var count = parseInt($(this).val()) || 1;
            var container = $('#hbp_floor_container');
            container.empty();
            for (var i = 1; i <= count; i++) {
                var floorHtml = '<div class="hbp_floor_section">' +
                    '<h3>Floor ' + i + '</h3>' +
                    '<p><label>Number of Rooms</label>' +
                    '<input type="number" name="rooms_' + i + '" value="1" min="1" class="small-text"></p>' +
                    '<div class="hbp_room_section">' +
                    '<h4>Room 1</h4>' +
                    '<p><label>Yearly Price</label>' +
                    '<input type="number" step="0.01" name="yearly_price_' + i + '_1" value="0" min="0" class="small-text"></p>' +
                    '<p><label>Monthly Price</label>' +
                    '<input type="number" step="0.01" name="monthly_price_' + i + '_1" value="0" min="0" class="small-text"></p>' +
                    '<p><label>Daily Price</label>' +
                    '<input type="number" step="0.01" name="daily_price_' + i + '_1" value="0" min="0" class="small-text"></p>' +
                    '</div></div>';
                container.append(floorHtml);
            }
        });

        $(document).on('change', '[name^="rooms_"]', function() {
            var floorSection = $(this).closest('.hbp_floor_section');
            var floorNum = floorSection.index() + 1;
            var roomCount = parseInt($(this).val()) || 1;
            floorSection.find('.hbp_room_section').remove();
            for (var i = 1; i <= roomCount; i++) {
                var roomHtml = '<div class="hbp_room_section">' +
                    '<h4>Room ' + i + '</h4>' +
                    '<p><label>Yearly Price</label>' +
                    '<input type="number" step="0.01" name="yearly_price_' + floorNum + '_' + i + '" value="0" min="0" class="small-text"></p>' +
                    '<p><label>Monthly Price</label>' +
                    '<input type="number" step="0.01" name="monthly_price_' + floorNum + '_' + i + '" value="0" min="0" class="small-text"></p>' +
                    '<p><label>Daily Price</label>' +
                    '<input type="number" step="0.01" name="daily_price_' + floorNum + '_' + i + '" value="0" min="0" class="small-text"></p>' +
                    '</div>';
                floorSection.append(roomHtml);
            }
        });

        $('#hbp_upload_gallery').on('click', function(e) {
            e.preventDefault();
            var frame = wp.media({
                title: 'Select Gallery Images',
                button: { text: 'Use these images' },
                multiple: true
            });
            frame.on('select', function() {
                var attachments = frame.state().get('selection').toJSON();
                var ids = attachments.map(function(attachment) {
                    return attachment.id;
                });
                $('#hbp_gallery_ids').val(ids.join(','));
                var preview = $('#hbp_gallery_preview');
                preview.empty();
                attachments.forEach(function(attachment) {
                    preview.append('<img src="' + attachment.url + '" style="max-width: 100px; margin: 5px;">');
                });
            });
            frame.open();
        });
    });
    </script>
    <?php
}





    /**
     * Admin menu
     */
public static function admin_menu() {
    add_menu_page('Hotel Booking', 'Hotel Booking', 'manage_options', 'hbp-hotels', array(__CLASS__, 'admin_page'), 'dashicons-building');
    add_submenu_page('hbp-hotels', 'Add New Hotel', 'Add New', 'manage_options', 'hbp-hotels', array(__CLASS__, 'admin_page'));
    add_submenu_page('hbp-hotels', 'Hotel List', 'Hotel List', 'manage_options', 'hbp-hotel-list', array(__CLASS__, 'hotel_list_page'));
    add_submenu_page('hbp-hotels', 'Bookings', 'Bookings', 'manage_options', 'hbp-bookings', array(__CLASS__, 'bookings_page'));
    add_submenu_page('hbp-hotels', 'User Details', 'User Details', 'manage_options', 'hbp-user-details', array(__CLASS__, 'user_details_page'));
    add_submenu_page('hbp-hotels', 'Sessions', 'Sessions', 'manage_options', 'hbp-sessions', array(__CLASS__, 'sessions_page'));
    
}
        /**
     * Admin page for viewing user details
     */
public static function user_details_page() {
    global $wpdb;
    $table_users = $wpdb->prefix . 'hbp_users';

    // Handle toggle action
    if (isset($_GET['toggle_user']) && check_admin_referer('hbp_toggle_user_status')) {
        $user_id = intval($_GET['toggle_user']);
        $current_status = $wpdb->get_var($wpdb->prepare("SELECT status FROM $table_users WHERE id = %d", $user_id));
        $new_status = ($current_status == 'active' || empty($current_status)) ? 'inactive' : 'active';
        $result = $wpdb->update(
            $table_users,
            ['status' => $new_status],
            ['id' => $user_id],
            ['%s'],
            ['%d']
        );
        if ($result === false) {
            echo '<div class="error"><p>Failed to toggle user status: ' . esc_html($wpdb->last_error) . '</p></div>';
            error_log('Hotel Booking Plugin: Failed to toggle user status for ID ' . $user_id . ' - ' . $wpdb->last_error);
        } else {
            echo '<div class="updated"><p>User status updated successfully!</p></div>';
        }
    }

    // Handle delete action
    if (isset($_GET['delete_user']) && check_admin_referer('hbp_delete_user')) {
        $user_id = intval($_GET['delete_user']);
        $result = $wpdb->delete($table_users, ['id' => $user_id], ['%d']);
        if ($result === false) {
            echo '<div class="error"><p>Failed to delete user: ' . esc_html($wpdb->last_error) . '</p></div>';
            error_log('Hotel Booking Plugin: Failed to delete user ID ' . $user_id . ' - ' . $wpdb->last_error);
        } else {
            echo '<div class="updated"><p>User deleted successfully!</p></div>';
        }
    }

    // Add status column if not exists
    $status_column_exists = $wpdb->get_results("SHOW COLUMNS FROM $table_users LIKE 'status'");
    if (empty($status_column_exists)) {
        $wpdb->query("ALTER TABLE $table_users ADD status VARCHAR(20) DEFAULT 'active' NOT NULL");
    }

    $users = $wpdb->get_results("SELECT id, name, email, phone, address, password, created_at, status FROM $table_users");

    ?>
    <div class="wrap">
        <h1>User Details</h1>
        <?php if (empty($users)): ?>
            <div class="notice notice-info"><p>No users found.</p></div>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Address</th>
                        <th>Password</th>
                        <th>Created At</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td><?php echo esc_html($user->name); ?></td>
                            <td><?php echo esc_html($user->email ?: 'N/A'); ?></td>
                            <td><?php echo esc_html($user->phone); ?></td>
                            <td><?php echo esc_html($user->address ?: 'N/A'); ?></td>
                            <td><?php echo esc_html($user->password); ?></td>
                            <td><?php echo esc_html($user->created_at); ?></td>
                            <td><?php echo esc_html($user->status ?: 'active'); ?></td>
                            <td>
                                <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=hbp-user-details&toggle_user=' . $user->id), 'hbp_toggle_user_status'); ?>" class="button">
                                    <?php echo ($user->status == 'active' || empty($user->status)) ? 'Deactivate' : 'Activate'; ?>
                                </a>
                                <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=hbp-user-details&delete_user=' . $user->id), 'hbp_delete_user'); ?>" class="button" onclick="return confirm('Are you sure you want to delete this user? This action cannot be undone.');">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
}

    /**
     * Admin page for settings
     */
    public static function settings_page() {
        if (file_exists(HBP_PLUGIN_PATH . 'includes/settings.php')) {
            require_once HBP_PLUGIN_PATH . 'includes/settings.php';
        } else {
            error_log('Hotel Booking Plugin: Failed to include settings.php - File not found');
            ?>
            <div class="wrap">
                <h1>Settings</h1>
                <div class="error"><p>Settings module is missing.</p></div>
            </div>
            <?php
        }
    }

    /**
     * Handle toggle user status
     */
    public static function handle_toggle_user() {
        if (isset($_GET['toggle_user']) && check_admin_referer('hbp_toggle_user_status')) {
            global $wpdb;
            $user_id = intval($_GET['toggle_user']);
            $table_users = $wpdb->prefix . 'hbp_users';
            $current_status = $wpdb->get_var($wpdb->prepare("SELECT status FROM $table_users WHERE id = %d", $user_id));
            $new_status = ($current_status == 'active' || empty($current_status)) ? 'inactive' : 'active';
            $result = $wpdb->update(
                $table_users,
                ['status' => $new_status],
                ['id' => $user_id],
                ['%s'],
                ['%d']
            );
            if ($result === false) {
                error_log('Hotel Booking Plugin: Failed to toggle user status for ID ' . $user_id . ' - ' . $wpdb->last_error);
            }
            wp_safe_redirect(admin_url('admin.php?page=hbp-user-details'));
            exit;
        }
    }





    /**
     * Admin page for viewing hotel list
     */
    public static function hotel_list_page() {
        global $wpdb;
        $table_hotels = $wpdb->prefix . 'hbp_hotels';
        $table_floors = $wpdb->prefix . 'hbp_floors';
        $table_rooms = $wpdb->prefix . 'hbp_rooms';
        $table_bookings = $wpdb->prefix . 'hbp_bookings';

        // Handle delete action
        if (isset($_GET['delete']) && check_admin_referer('hbp_delete_hotel')) {
            $hotel_id = intval($_GET['delete']);
            $wpdb->delete($table_bookings, ['hotel_id' => $hotel_id], ['%d']);
            $wpdb->delete($table_rooms, ['hotel_id' => $hotel_id], ['%d']);
            $wpdb->delete($table_floors, ['hotel_id' => $hotel_id], ['%d']);
            $wpdb->delete($table_hotels, ['id' => $hotel_id], ['%d']);
            if ($wpdb->last_error) {
                echo '<div class="error"><p>Failed to delete hotel: ' . esc_html($wpdb->last_error) . '</p></div>';
                error_log('Hotel Booking Plugin: Failed to delete hotel ID ' . $hotel_id . ' - ' . $wpdb->last_error);
            } else {
                echo '<div class="updated"><p>Hotel deleted successfully!</p></div>';
            }
        }

        $hotels = $wpdb->get_results("
            SELECT h.id, h.name, h.thumbnail, h.description, h.gallery, COUNT(f.id) as total_floors, 
                   SUM(f.total_rooms) as total_rooms, SUM(f.available_rooms) as available_rooms, 
                   MIN(r.daily_price) as min_price, h.status
            FROM $table_hotels h
            LEFT JOIN $table_floors f ON h.id = f.hotel_id
            LEFT JOIN $table_rooms r ON f.id = r.floor_id
            GROUP BY h.id
            HAVING total_floors > 0
        ");

        ?>
        <div class="wrap">
            <h1>Hotel List</h1>
            <?php if (empty($hotels)): ?>
                <div class="notice notice-info"><p>No hotels found. Add a new hotel to get started.</p></div>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Thumbnail</th>
                            <th>Gallery Images</th>
                            <th>Description</th>
                            <th>Total Floors</th>
                            <th>Total Rooms</th>
                            <th>Available Rooms</th>
                            <th>Min Daily Price</th>
                            <th>Shortcode</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($hotels as $hotel): ?>
                            <tr>
                                <td><?php echo esc_html($hotel->name); ?></td>
                                <td>
                                    <?php if (!empty($hotel->thumbnail)): ?>
                                        <img src="<?php echo esc_url($hotel->thumbnail); ?>" style="max-width: 100px; height: auto;">
                                    <?php else: ?>
                                        No Image
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($hotel->gallery)): ?>
                                        <?php $gallery_urls = explode(',', $hotel->gallery); ?>
                                        <?php foreach ($gallery_urls as $url): ?>
                                            <img src="<?php echo esc_url($url); ?>" style="max-width: 50px; height: auto; margin-right: 5px;">
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        No Gallery
                                    <?php endif; ?>
                                </td>
                                <td><?php echo wp_kses_post($hotel->description ?: 'No description available'); ?></td>
                                <td><?php echo esc_html($hotel->total_floors); ?></td>
                                <td><?php echo esc_html($hotel->total_rooms ?: 0); ?></td>
                                <td><?php echo esc_html($hotel->available_rooms ?: 0); ?></td>
                                <td><?php echo esc_html(number_format($hotel->min_price ?: 0, 2)); ?></td>
                                <td><code>[hbp_hotel_detail hotel_id="<?php echo esc_attr($hotel->id); ?>"]</code></td>
                                <td>
                                    <a href="<?php echo admin_url('admin.php?page=hbp-hotels&edit=' . $hotel->id); ?>" class="button">Edit</a>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=hbp-hotel-list&toggle=' . $hotel->id), 'hbp_toggle_hotel'); ?>" class="button">
                                        <?php echo ($hotel->status == 'active') ? 'Deactivate' : 'Activate'; ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }


/**
 * Admin page for viewing bookings
 */
public static function bookings_page() {
    global $wpdb;
    $table_booking = $wpdb->prefix . 'hbp_booking';
    $table_hotels = $wpdb->prefix . 'hbp_hotels';
    $table_rooms = $wpdb->prefix . 'hbp_rooms';
    $table_users = $wpdb->prefix . 'hbp_users';

    // Handle delete action
    if (isset($_GET['delete_booking']) && check_admin_referer('hbp_delete_booking')) {
        $booking_id = intval($_GET['delete_booking']);
        $result = $wpdb->delete($table_booking, ['id' => $booking_id], ['%d']);
        if ($result === false) {
            echo '<div class="error"><p>Failed to delete booking: ' . esc_html($wpdb->last_error) . '</p></div>';
            error_log('Hotel Booking Plugin: Failed to delete booking ID ' . $booking_id . ' - ' . $wpdb->last_error);
        } else {
            echo '<div class="updated"><p>Booking deleted successfully!</p></div>';
        }
    }

    // Fetch bookings with user details
    $bookings = $wpdb->get_results("
        SELECT b.*, h.name as hotel_name, r.room_number, u.name as user_name, u.email as user_email, u.phone as user_phone
        FROM $table_booking b
        JOIN $table_hotels h ON b.hotel_id = h.id
        JOIN $table_rooms r ON b.room_id = r.id
        LEFT JOIN $table_users u ON b.user_id = u.id
        ORDER BY b.created_at DESC
    ");

    if ($wpdb->last_error) {
        error_log('Hotel Booking Plugin: Failed to fetch bookings - ' . $wpdb->last_error);
        echo '<div class="error"><p>Error fetching bookings: ' . esc_html($wpdb->last_error) . '</p></div>';
    }
    ?>
    <div class="wrap">
        <h1>Bookings</h1>
        <?php if (empty($bookings)): ?>
            <div class="notice notice-info"><p>No bookings found.</p></div>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>User Name</th>
                        <th>User Email</th>
                        <th>User Phone</th>
                        <th>Hotel</th>
                        <th>Room</th>
                        <th>Package</th>
                        <th>Check-in</th>
                        <th>Check-out</th>
                        <th>Total Cost</th>
                        <th>Status</th>
                        <th>Booked On</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bookings as $booking): ?>
                        <tr>
                            <td><?php echo esc_html($booking->id); ?></td>
                            <td><?php echo esc_html($booking->user_name ?: 'N/A'); ?></td>
                            <td><?php echo esc_html($booking->user_email ?: 'N/A'); ?></td>
                            <td><?php echo esc_html($booking->user_phone ?: 'N/A'); ?></td>
                            <td><?php echo esc_html($booking->hotel_name); ?></td>
                            <td><?php echo esc_html($booking->room_number); ?></td>
                            <td><?php echo esc_html(ucfirst($booking->package_type)); ?></td>
                            <td><?php echo esc_html(date('M d, Y', strtotime($booking->check_in))); ?></td>
                            <td><?php echo esc_html(date('M d, Y', strtotime($booking->check_out))); ?></td>
                            <td>₹<?php echo esc_html(number_format($booking->total_cost, 2)); ?></td>
                            <td><?php echo esc_html($booking->status); ?></td>
                            <td><?php echo esc_html(date('M d, Y', strtotime($booking->created_at))); ?></td>
                            <td>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=hbp-bookings&edit_booking=' . $booking->id)); ?>" class="button">Edit</a>
                                <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=hbp-bookings&delete_booking=' . $booking->id), 'hbp_delete_booking'); ?>" class="button">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
}


    /**
     * Handle toggle hotel status
     */
    public static function handle_toggle_hotel() {
        if (isset($_GET['toggle']) && check_admin_referer('hbp_toggle_hotel')) {
            global $wpdb;
            $hotel_id = intval($_GET['toggle']);
            $table_hotels = $wpdb->prefix . 'hbp_hotels';
            $current_status = $wpdb->get_var($wpdb->prepare("SELECT status FROM $table_hotels WHERE id = %d", $hotel_id));
            $new_status = ($current_status == 'active') ? 'inactive' : 'active';
            $result = $wpdb->update(
                $table_hotels,
                ['status' => $new_status],
                ['id' => $hotel_id],
                ['%s'],
                ['%d']
            );
            if ($result === false) {
                error_log('Hotel Booking Plugin: Failed to toggle hotel status for ID ' . $hotel_id . ' - ' . $wpdb->last_error);
            }
            wp_safe_redirect(admin_url('admin.php?page=hbp-hotel-list'));
            exit;
        }
    }



    /**
     * Enqueue styles and scripts
     */
    public static function enqueue_assets() {
        wp_enqueue_style('hbp-style', plugins_url('css/style.css', __FILE__), [], '1.8.3');
        wp_enqueue_script('hbp-script', plugins_url('hbp-script.js', __FILE__), ['jquery'], '1.8.3', true);
        wp_localize_script('hbp-script', 'hbp_ajax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hbp_book_room')
        ]);
        wp_localize_script('hbp-script', 'hbp_auth', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hbp_auth_nonce')
        ]);
        wp_localize_script('hbp-script', 'hbp_urls', [
            'home_url' => home_url(),
            'login_url' => home_url('/login')
        ]);
    }

/**
 * Hotel grid shortcode - Single column layout for main page
 */
/**
 * Hotel grid shortcode - Single column layout for main page
 */

    public static function hotel_grid_shortcode() {
    global $wpdb;
    $table_hotels = $wpdb->prefix . 'hbp_hotels';
    $table_floors = $wpdb->prefix . 'hbp_floors';
    $table_rooms = $wpdb->prefix . 'hbp_rooms';
    $hotels = $wpdb->get_results("
        SELECT h.id, h.name, h.thumbnail, h.description, h.gallery, 
               COUNT(f.id) as total_floors, SUM(f.total_rooms) as total_rooms, 
               SUM(f.available_rooms) as available_rooms, MIN(r.yearly_price) as min_price
        FROM $table_hotels h
        LEFT JOIN $table_floors f ON h.id = f.hotel_id
        LEFT JOIN $table_rooms r ON f.id = r.floor_id
        WHERE h.status = 'active'
        GROUP BY h.id
        HAVING total_floors > 0
    ");

    $theme_color = get_option('hbp_theme_color', '#28a745');

    ob_start();
    ?>
    <div class="hbp-hotel-grid">
        <style>
            .hbp-hotel-grid {
                max-width: 1200px;
                margin: 0 auto;
                padding: 20px;
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(360px, 1fr));
                gap: 20px;
            }
            .hbp-hotel-card {
                background: #fff;
                border: 1px solid #ddd;
                border-radius: 8px;
                padding: 20px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.1);
                transition: transform 0.3s ease, box-shadow 0.3s ease;
                display: flex;
                flex-direction: column;
                height: 100%;
            }
            .hbp-hotel-card:hover {
                transform: translateY(-2px);
                box-shadow: 0 4px 16px rgba(0,0,0,0.15);
            }
            .hbp-hotel-thumbnail {
                width: 100%;
                height: 200px;
                object-fit: cover;
                border-radius: 6px;
                margin-bottom: 15px;
            }
            .hbp-placeholder-image {
                width: 100%;
                height: 200px;
                background: #f0f0f0;
                border-radius: 6px;
                display: flex;
                align-items: center;
                justify-content: center;
                color: #666;
                font-size: 14px;
                margin-bottom: 15px;
            }
            .hbp-hotel-content {
                flex: 1;
                display: flex;
                flex-direction: column;
            }
            .hbp-hotel-name {
                font-size: 24px;
                font-weight: bold;
                margin: 0 0 10px 0;
                color: #333;
            }
            .hbp-hotel-description {
                color: #666;
                margin-bottom: 15px;
                line-height: 1.4;
                flex-grow: 1;
            }
            .hbp-hotel-details {
                display: flex;
                flex-wrap: wrap;
                gap: 15px;
                margin-bottom: 15px;
            }
            .hbp-hotel-detail-item {
                font-size: 14px;
                color: #555;
            }
            .hbp-hotel-detail-item strong {
                color: #333;
            }
            .hbp-hotel-price {
                font-size: 20px;
                font-weight: bold;
                color: #e74c3c;
                margin-bottom: 15px;
            }
            .hbp-hotel-actions {
                display: flex;
                gap: 10px;
            }
            .hbp-view-details, .hbp-book-btn {
                padding: 8px 16px;
                border-radius: 4px;
                text-decoration: none;
                font-size: 14px;
                transition: background-color 0.3s ease;
            }
            .hbp-view-details {
                background: #3498db;
                color: white;
            }
            .hbp-view-details:hover {
                background: #2980b9;
            }
            .hbp-book-btn {
                background: <?php echo esc_attr($theme_color); ?>;
                color: white;
                border: none;
                cursor: pointer;
            }
            .hbp-book-btn:hover {
                background: <?php echo esc_attr(self::darken_color($theme_color, 0.1)); ?>;
            }
            .hbp-book-btn:disabled {
                background: #bdc3c7;
                cursor: not-allowed;
            }
            @media (max-width: 1024px) {
                .hbp-hotel-grid {
                    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
                }
            }
            @media (max-width: 768px) {
                .hbp-hotel-grid {
                    grid-template-columns: 1fr;
                }
                .hbp-hotel-card {
                    text-align: center;
                }
                .hbp-hotel-details {
                    justify-content: center;
                }
            }
        </style>
        <?php if (empty($hotels)): ?>
            <div style="text-align: center; padding: 40px; color: #666;">
                <h3>No hotels available at the moment.</h3>
                <p>Please check back later for updates.</p>
            </div>
        <?php else: ?>
            <?php foreach ($hotels as $hotel): ?>
                <div class="hbp-hotel-card">
                    <?php if (!empty($hotel->thumbnail)): ?>
                        <img src="<?php echo esc_url($hotel->thumbnail); ?>" alt="<?php echo esc_attr($hotel->name); ?>" class="hbp-hotel-thumbnail">
                    <?php else: ?>
                        <div class="hbp-placeholder-image">No Image</div>
                    <?php endif; ?>
                    <div class="hbp-hotel-content">
                        <h3 class="hbp-hotel-name"><?php echo esc_html($hotel->name); ?></h3>
                        <p class="hbp-hotel-description">
                            <?php 
                            $description = $hotel->description ?: 'No description available';
                            echo wp_kses_post(mb_substr($description, 0, 100) . (mb_strlen($description) > 100 ? '...' : ''));
                            ?>
                        </p>
                        <div class="hbp-hotel-details">
                            <span class="hbp-hotel-detail-item"><strong>Floors:</strong> <?php echo esc_html($hotel->total_floors); ?></span>
                            <span class="hbp-hotel-detail-item"><strong>Total Rooms:</strong> <?php echo esc_html($hotel->total_rooms ?: 0); ?></span>
                            <span class="hbp-hotel-detail-item"><strong>Available Rooms:</strong> <?php echo esc_html($hotel->available_rooms ?: 0); ?></span>
                        </div>
                        <div class="hbp-hotel-price">
                            ₹<?php echo esc_html(number_format(($hotel->min_price ?: 0) * 1, 0)); ?>/year
                        </div>
                        <div class="hbp-hotel-actions">
                            <?php
                            $page_slug = sanitize_title($hotel->name);
                            $existing_page = get_page_by_path($page_slug, OBJECT, 'page');
                            $booking_url = $existing_page ? esc_url(get_permalink($existing_page->ID)) : '#';
                            $has_available_rooms = ($hotel->available_rooms > 0);
                            ?>
                            <a href="<?php echo $booking_url; ?>" class="hbp-book-btn hbp-grid-btn" <?php echo !$has_available_rooms ? 'style="background: #bdc3c7; cursor: not-allowed;"' : ''; ?>>
                                <?php echo $has_available_rooms ? 'Book Now' : 'No Rooms Available'; ?>
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
    }

public static function hotel_console_shortcode() {
    global $wpdb;
    $table_hotels = $wpdb->prefix . 'hbp_hotels';
    $table_floors = $wpdb->prefix . 'hbp_floors';
    $table_rooms = $wpdb->prefix . 'hbp_rooms';
    $hotels = $wpdb->get_results("
        SELECT h.id, h.name, h.thumbnail, h.description, h.gallery, 
               COUNT(f.id) as total_floors, SUM(f.total_rooms) as total_rooms, 
               SUM(f.available_rooms) as available_rooms, MIN(r.yearly_price) as min_price
        FROM $table_hotels h
        LEFT JOIN $table_floors f ON h.id = f.hotel_id
        LEFT JOIN $table_rooms r ON f.id = r.floor_id
        WHERE h.status = 'active'
        GROUP BY h.id
        HAVING total_floors > 0
    ");

    $theme_color = get_option('hbp_theme_color', '#28a745');

    ob_start();
    ?>
    <div class="hbp-hotel-console">
        <style>
           .hbp-hotel-console {
    max-width: 100%;
    margin: 0 auto;
    padding: 20px;
    overflow: hidden;
    border-radius: 12px;
    position: relative;
    }

    .hbp-hotel-console-track {
    display: flex;
    width: fit-content;
    animation: scrollConsole 45s linear infinite;
    gap: 25px;
    padding: 10px 0;
    }

    @keyframes scrollConsole {
                    0% {
                        transform: translateX(0); /* Start from current position */
                    }
                    5% {
                        transform: translateX(0); /* Stay in place for a moment */
                    }
                    100% {
                        transform: translateX(-100%); /* Then scroll to the left */
                    }
                }

    .hbp-hotel-console-track:hover {
    animation-play-state: paused;
    }

    .hbp-hotel-console-card {
    background: #ffffff;
    border: 1px solid #e0e0e0;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    display: flex;
    flex-direction: column;
    min-width: calc((100vw - 140px) / 3);
    max-width: calc((100vw - 140px) / 3);
    height: 440px;
    flex-shrink: 0;
    position: relative;
    overflow: hidden;
    }

    .hbp-hotel-console-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 2px;
    background: linear-gradient(90deg, transparent, <?php echo esc_attr($theme_color); ?>, transparent);
    opacity: 0;
    transition: opacity 0.3s ease;
    }

    .hbp-hotel-console-card:hover {
    transform: translateY(-8px) scale(1.02);
    box-shadow: 0 12px 40px rgba(<?php echo esc_attr(self::hex_to_rgb($theme_color)); ?>,0.2);
    border-color: <?php echo esc_attr($theme_color); ?>;
    }

    .hbp-hotel-console-card:hover::before {
    opacity: 1;
    }   

    .hbp-hotel-console-thumbnail {
    width: 100%;
    height: 140px;
    object-fit: cover;
    border-radius: 8px;
    margin-bottom: 15px;
    transition: transform 0.3s ease;
    border: 1px solid #e0e0e0;
    background: #f8f9fa;
    }

    .hbp-hotel-console-card:hover .hbp-hotel-console-thumbnail {
    transform: scale(1.05);
    }

    .hbp-console-placeholder-image {
    width: 100%;
    height: 140px;
    background: #f8f9fa;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #6c757d;
    font-size: 14px;
    margin-bottom: 15px;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    border: 1px solid #e0e0e0;
    position: relative;
    overflow: hidden;
    }

    .hbp-console-placeholder-image::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
    animation: shimmer 2s infinite;
    }

    @keyframes shimmer {
    0% { transform: translateX(-100%); }
    100% { transform: translateX(100%); }
    }

    .hbp-hotel-console-content {
    flex: 1;
    display: flex;
    flex-direction: column;
    }

    .hbp-hotel-console-name {
    font-size: 20px;
    font-weight: 600;
    margin: 0 0 15px 0;
    color: #333;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    line-height: 1.3;
    }

    .hbp-hotel-console-description {
    color: #ccc;
    margin-bottom: 15px;
    line-height: 1.5;
    flex-grow: 1;
    font-family: 'Courier New', monospace;
    font-size: 13px;
    opacity: 0.9;
    }

    .hbp-hotel-console-details {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin-bottom: 15px;
    }

    .hbp-hotel-console-detail-item {
    font-size: 14px;
    color: #555;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    display: flex;
    align-items: center;
    gap: 5px;
    }

    .hbp-hotel-console-detail-item strong {
    color: #333;
    font-weight: 600;
    }

    .hbp-hotel-console-price {
    font-size: 18px;
    font-weight: 600;
    color: #dc3545;
    margin-bottom: 15px;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    }

    .hbp-hotel-console-actions {
    display: flex;
    gap: 12px;
    }

    .hbp-console-view-details, .hbp-console-book-btn {
    padding: 10px 16px;
    border-radius: 4px;
    text-decoration: none;
    font-size: 14px;
    transition: all 0.3s ease;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    font-weight: 500;
    position: relative;
    overflow: hidden;
    display: inline-block;
    text-align: center;
    }

    .hbp-console-view-details {
    background: #0066cc;
    color: white;
    border-color: #0066cc;
    box-shadow: 0 0 20px rgba(0,102,204,0.3);
    }

    .hbp-console-view-details:hover {
    background: transparent;
    color: #0066cc;
    border-color: #0066cc;
    box-shadow: 0 0 30px rgba(0,102,204,0.5);
    transform: translateY(-2px);
    }

    .hbp-console-book-btn {
    background: <?php echo esc_attr($theme_color); ?>;
    color: white;
    border: none;
    cursor: pointer;
    flex: 1;
    font-weight: 500;
    border-radius: 4px;
    padding: 10px 16px;
    font-size: 14px;
    transition: all 0.3s ease;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    text-decoration: none;
    display: inline-block;
    text-align: center;
    }

    .hbp-console-book-btn:hover {
    background: <?php echo esc_attr(self::darken_color($theme_color, 0.1)); ?>;
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(<?php echo esc_attr(self::hex_to_rgb($theme_color)); ?>,0.3);
    }

    .hbp-console-book-btn:disabled {
    background: #6c757d;
    color: #fff;
    cursor: not-allowed;
    box-shadow: none;
    }

    .hbp-console-no-hotels {
    text-align: center;
    padding: 60px;
    color: #00ff00;
    font-family: 'Courier New', monospace;
    font-size: 18px;
    text-transform: uppercase;
    letter-spacing: 2px;
    }

    .hbp-console-no-hotels h3 {
    color: #ff6b6b;
    margin-bottom: 20px;
    font-size: 24px;
    text-shadow: 0 0 20px rgba(255,107,107,0.5);
    animation: pulse 2s infinite;
    }

    @keyframes pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.7; }
    }

    .hbp-console-no-hotels p {
    color: #ccc;
    font-size: 14px;
    opacity: 0.8;
    }

    /* Remove console-style effects */
    .hbp-hotel-console::before {
    display: none;
    }

    .hbp-hotel-console::after {
    display: none;
    }

/* Responsive adjustments */
    @media (max-width: 1024px) {
    .hbp-hotel-console-card {
        min-width: calc((100vw - 100px) / 2);
        max-width: calc((100vw - 100px) / 2);
        height: 450px;
    }
    
    .hbp-hotel-console-thumbnail,
    .hbp-console-placeholder-image {
        height: 140px;
    }
    
    .hbp-hotel-console-track {
        gap: 20px;
    }
    }

    @media (max-width: 768px) {
    .hbp-hotel-console-card {
        min-width: calc(100vw - 80px);
        max-width: calc(100vw - 80px);
        height: 420px;
    }
    
    .hbp-hotel-console-thumbnail,
    .hbp-console-placeholder-image {
        height: 120px;
    }
    
    .hbp-hotel-console-name {
        font-size: 18px;
    }
    
    .hbp-hotel-console-price {
        font-size: 16px;
    }
    
    .hbp-hotel-console-track {
        gap: 15px;
    }
    }
        </style>
        <?php if (empty($hotels)): ?>
            <div class="hbp-console-no-hotels">
                <h3>>>> NO HOTELS AVAILABLE <<<</h3>
                <p>SYSTEM STATUS: AWAITING DATA...</p>
            </div>
        <?php else: ?>
            <div class="hbp-hotel-console-track">
                <?php 
                // Duplicate hotels for seamless looping
                $duplicated_hotels = array_merge($hotels, $hotels);
                foreach ($duplicated_hotels as $hotel): 
                ?>
                    <div class="hbp-hotel-console-card">
                        <?php if (!empty($hotel->thumbnail)): ?>
                            <img src="<?php echo esc_url($hotel->thumbnail); ?>" alt="<?php echo esc_attr($hotel->name); ?>" class="hbp-hotel-console-thumbnail">
                        <?php else: ?>
                            <div class="hbp-console-placeholder-image">No Image</div>
                        <?php endif; ?>
                        <div class="hbp-hotel-console-content">
                            <h3 class="hbp-hotel-console-name"><?php echo esc_html($hotel->name); ?></h3>
                            <div class="hbp-hotel-console-details">
                                <span class="hbp-hotel-console-detail-item">
                                    <span>Floors:</span>
                                    <strong><?php echo esc_html($hotel->total_floors); ?></strong>
                                </span>
                                <span class="hbp-hotel-console-detail-item">
                                    <span>Total Rooms:</span>
                                    <strong><?php echo esc_html($hotel->total_rooms ?: 0); ?></strong>
                                </span>
                                <span class="hbp-hotel-console-detail-item">
                                    <span>Available Rooms:</span>
                                    <strong><?php echo esc_html($hotel->available_rooms ?: 0); ?></strong>
                                </span>
                            </div>
                            <div class="hbp-hotel-console-price">
                                ₹<?php echo esc_html(number_format(($hotel->min_price ?: 0) * 1, 0)); ?>/year
                            </div>
                            <div class="hbp-hotel-console-actions">
                                <?php
                                $page_slug = sanitize_title($hotel->name);
                                $existing_page = get_page_by_path($page_slug, OBJECT, 'page');
                                $booking_url = $existing_page ? esc_url(get_permalink($existing_page->ID)) : '#';
                                $has_available_rooms = ($hotel->available_rooms > 0);
                                ?>
                                <a href="<?php echo $booking_url; ?>" class="hbp-console-book-btn hbp-console-btn" <?php echo !$has_available_rooms ? 'style="background: #6c757d; color: #fff; cursor: not-allowed; box-shadow: none;"' : ''; ?>>
                                    <?php echo $has_available_rooms ? 'Book Now' : 'No Rooms'; ?>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Convert hex color to RGB
 * @param string $hex The hex color code
 * @return string RGB values
 */
private static function hex_to_rgb($hex) {
    $hex = str_replace('#', '', $hex);
    if (strlen($hex) == 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
    return "$r,$g,$b";
}

/**
 * Darken a hex color
 * @param string $hex The hex color code
 * @param float $amount The amount to darken (0 to 1)
 * @return string Darkened hex color
 */
private static function darken_color($hex, $amount) {
    $hex = str_replace('#', '', $hex);
    if (strlen($hex) == 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    $r = max(0, hexdec(substr($hex, 0, 2)) * (1 - $amount));
    $g = max(0, hexdec(substr($hex, 2, 2)) * (1 - $amount));
    $b = max(0, hexdec(substr($hex, 4, 2)) * (1 - $amount));
    return sprintf("#%02x%02x%02x", $r, $g, $b);
}

/**
 * Hotel list shortcode - Detailed single page layout
 */
public static function hotel_list_shortcode() {
    global $wpdb;
    $table_hotels = $wpdb->prefix . 'hbp_hotels';
    $table_floors = $wpdb->prefix . 'hbp_floors';
    $table_rooms = $wpdb->prefix . 'hbp_rooms';
    $hotels = $wpdb->get_results("
        SELECT h.id, h.name, h.thumbnail, h.description, h.gallery, 
               COUNT(f.id) as total_floors, SUM(f.total_rooms) as total_rooms, 
               SUM(f.available_rooms) as available_rooms, MIN(r.yearly_price) as min_price
        FROM $table_hotels h
        LEFT JOIN $table_floors f ON h.id = f.hotel_id
        LEFT JOIN $table_rooms r ON f.id = r.floor_id
        WHERE h.status = 'active'
        GROUP BY h.id
        HAVING total_floors > 0
    ");

    $theme_color = get_option('hbp_theme_color', '#28a745');

    ob_start();
    ?>
    <div class="hbp-hotel-list">
        <style>
            .hbp-hotel-list {
                max-width: 1400px;
                margin: 0 auto;
                padding: 20px;
            }
            .hbp-hotel-list h2 {
                text-align: center;
                color: #333;
                margin-bottom: 30px;
                font-size: 32px;
            }
            .hbp-hotel-table {
                width: 100%;
                border-collapse: collapse;
                background: white;
                box-shadow: 0 4px 16px rgba(0,0,0,0.1);
                border-radius: 8px;
                overflow: hidden;
            }
            .hbp-hotel-table thead {
                background: linear-gradient(135deg, <?php echo esc_attr($theme_color); ?> 0%, <?php echo esc_attr(self::darken_color($theme_color, 0.2)); ?> 100%);
                color: white;
            }
            .hbp-hotel-table th {
                padding: 15px 12px;
                text-align: left;
                font-weight: 600;
                font-size: 14px;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            .hbp-hotel-table td {
                padding: 20px 12px;
                border-bottom: 1px solid #f0f0f0;
                vertical-align: top;
            }
            .hbp-hotel-table tbody tr:hover {
                background: #f8f9fa;
            }
            .hbp-hotel-table tbody tr:last-child td {
                border-bottom: none;
            }
            .hbp-hotel-thumbnail-cell {
                width: 120px;
            }
            .hbp-hotel-thumbnail-list {
                width: 100px;
                height: 70px;
                object-fit: cover;
                border-radius: 6px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            }
            .hbp-placeholder-image-list {
                width: 100px;
                height: 70px;
                background: #f0f0f0;
                border-radius: 6px;
                display: flex;
                align-items: center;
                justify-content: center;
                color: #666;
                font-size: 10px;
                text-align: center;
            }
            .hbp-hotel-name-list {
                font-weight: bold;
                color: #333;
                font-size: 18px;
                margin-bottom: 5px;
            }
            .hbp-hotel-description-list {
                color: #666;
                font-size: 14px;
                line-height: 1.4;
            }
            .hbp-hotel-stats {
                display: flex;
                flex-direction: column;
                gap: 5px;
            }
            .hbp-hotel-stat-item {
                display: flex;
                align-items: center;
                font-size: 14px;
                color: #555;
            }
            .hbp-hotel-stat-item i {
                margin-right: 5px;
                width: 16px;
                color: <?php echo esc_attr($theme_color); ?>;
            }
            .hbp-hotel-price-list {
                font-size: 18px;
                font-weight: bold;
                color: #e74c3c;
                text-align: center;
            }
            .hbp-hotel-actions-list {
                display: flex;
                flex-direction: column;
                gap: 8px;
                min-width: 120px;
            }
            .hbp-view-details-list, .hbp-book-btn-list {
                padding: 8px 16px;
                border-radius: 4px;
                text-decoration: none;
                font-size: 12px;
                text-align: center;
                transition: all 0.3s ease;
                border: none;
                cursor: pointer;
            }
            .hbp-view-details-list {
                background: #3498db;
                color: white;
            }
            .hbp-view-details-list:hover {
                background: #2980b9;
                transform: translateY(-1px);
            }
            .hbp-book-btn-list {
                background: <?php echo esc_attr($theme_color); ?>;
                color: white;
            }
            .hbp-book-btn-list:hover {
                background: <?php echo esc_attr(self::darken_color($theme_color, 0.1)); ?>;
                transform: translateY(-1px);
            }
            .hbp-book-btn-list:disabled {
                background: #bdc3c7;
                cursor: not-allowed;
                transform: none;
            }
            @media (max-width: 1200px) {
                .hbp-hotel-table {
                    font-size: 12px;
                }
                .hbp-hotel-table th, .hbp-hotel-table td {
                    padding: 10px 8px;
                }
            }
            @media (max-width: 768px) {
                .hbp-hotel-table, .hbp-hotel-table thead, .hbp-hotel-table tbody, .hbp-hotel-table th, .hbp-hotel-table td, .hbp-hotel-table tr {
                    display: block;
                }
                .hbp-hotel-table thead tr {
                    position: absolute;
                    top: -9999px;
                    left: -9999px;
                }
                .hbp-hotel-table tr {
                    border: 1px solid #ccc;
                    margin-bottom: 10px;
                    padding: 10px;
                    border-radius: 8px;
                }
                .hbp-hotel-table td {
                    border: none;
                    position: relative;
                    padding-left: 30%;
                    padding-top: 10px;
                    padding-bottom: 10px;
                }
                .hbp-hotel-table td:before {
                    content: attr(data-label);
                    position: absolute;
                    left: 6px;
                    width: 25%;
                    padding-right: 10px;
                    white-space: nowrap;
                    font-weight: bold;
                    color: #333;
                }
            }
        </style>
        <?php if (empty($hotels)): ?>
            <div style="text-align: center; padding: 40px; color: #666;">
                <h3>No hotels available at the moment.</h3>
                <p>Please check back later for updates.</p>
            </div>
        <?php else: ?>
            <h2>Available Hotels</h2>
            <table class="hbp-hotel-table">
                <thead>
                    <tr>
                        <th>Image</th>
                        <th>Hotel Details</th>
                        <th>Facilities</th>
                        <th>Pricing</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($hotels as $hotel): ?>
                        <tr>
                            <td class="hbp-hotel-thumbnail-cell" data-label="Image">
                                <?php if (!empty($hotel->thumbnail)): ?>
                                    <img src="<?php echo esc_url($hotel->thumbnail); ?>" alt="<?php echo esc_attr($hotel->name); ?>" class="hbp-hotel-thumbnail-list">
                                <?php else: ?>
                                    <div class="hbp-placeholder-image-list">No Image</div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Hotel Details">
                                <div class="hbp-hotel-name-list"><?php echo esc_html($hotel->name); ?></div>
                                <div class="hbp-hotel-description-list"><?php echo wp_kses_post($hotel->description ?: 'No description available'); ?></div>
                            </td>
                            <td data-label="Facilities">
                                <div class="hbp-hotel-stats">
                                    <div class="hbp-hotel-stat-item">
                                        <i>🏢</i>
                                        <span><strong>Floors:</strong> <?php echo esc_html($hotel->total_floors); ?></span>
                                    </div>
                                    <div class="hbp-hotel-stat-item">
                                        <i>🛏️</i>
                                        <span><strong>Total Rooms:</strong> <?php echo esc_html($hotel->total_rooms ?: 0); ?></span>
                                    </div>
                                    <div class="hbp-hotel-stat-item">
                                        <i>✅</i>
                                        <span><strong>Available:</strong> <?php echo esc_html($hotel->available_rooms ?: 0); ?></span>
                                    </div>
                                </div>
                            </td>
                            <td class="hbp-hotel-price-list" data-label="Pricing">
                                ₹<?php echo esc_html(number_format(($hotel->min_price ?: 0) * 1, 0)); ?>/year
                            </td>
                            <td data-label="Actions">
                                <div class="hbp-hotel-actions-list">
                                    <?php
                                    $page_slug = sanitize_title($hotel->name);
                                    $existing_page = get_page_by_path($page_slug, OBJECT, 'page');
                                    $booking_url = $existing_page ? esc_url(get_permalink($existing_page->ID)) : '#';
                                    $has_available_rooms = ($hotel->available_rooms > 0);
                                    ?>
                                    <a href="<?php echo $booking_url; ?>" class="hbp-book-btn-list hbp-list-btn" <?php echo !$has_available_rooms ? 'style="background: #bdc3c7; cursor: not-allowed;"' : ''; ?>>
                                        <?php echo $has_available_rooms ? 'Book Now' : 'No Rooms Available'; ?>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}



/**
 * Hotel detail shortcode with authentication, product sync, and cart integration
 */
public static function hotel_detail_shortcode($atts) {
    // Log function call with timestamp
    error_log('=== hotel_detail_shortcode called at ' . date('Y-m-d H:i:s') . ' ===');

    // Shortcode attributes
    $atts = shortcode_atts(['hotel_id' => 0], $atts, 'hbp_hotel_detail');
    $hotel_id = intval($atts['hotel_id']) ?: (isset($_GET['hotel_id']) ? intval($_GET['hotel_id']) : 0);

    // Check if hotel_id is valid
    if (!$hotel_id) {
        error_log("No hotel_id specified in hotel_detail_shortcode");
        return '<div class="hbp-error">Error: No hotel specified. Please provide a valid hotel ID.</div>';
    }

    // Initialize WordPress database
    global $wpdb;
    if (!$wpdb) {
        error_log("wpdb not available in hotel_detail_shortcode");
        return '<div class="hbp-error">Error: Database connection unavailable. Please contact support.</div>';
    }

    // Define table names
    $table_hotels = $wpdb->prefix . 'hbp_hotels';
    $table_floors = $wpdb->prefix . 'hbp_floors';
    $table_rooms = $wpdb->prefix . 'hbp_rooms';

    // Check if tables exist
    $tables_exist = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_hotels)) === $table_hotels &&
                    $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_floors)) === $table_floors &&
                    $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_rooms)) === $table_rooms;
    if (!$tables_exist) {
        error_log("One or more required tables missing for hotel_id: $hotel_id");
        return '<div class="hbp-error">Error: Booking system unavailable due to missing database tables. Please contact support.</div>';
    }

    // Fetch hotel
    $hotel = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_hotels WHERE id = %d AND status = %s", $hotel_id, 'active'));
    if (!$hotel) {
        error_log("Hotel not found or inactive for hotel_id: $hotel_id");
        return '<div class="hbp-error">Error: Hotel not found or inactive.</div>';
    }
    if ($wpdb->last_error) {
        error_log("Database error fetching hotel for hotel_id: $hotel_id - " . $wpdb->last_error);
        return '<div class="hbp-error">Error: Database error fetching hotel data. Please contact support.</div>';
    }

    // Fetch floors
    $floors = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table_floors WHERE hotel_id = %d ORDER BY floor_number", $hotel_id));
    if ($wpdb->last_error) {
        error_log("Error fetching floors for hotel_id: $hotel_id - " . $wpdb->last_error);
        return '<div class="hbp-error">Error: Unable to fetch floor data. Please contact support.</div>';
    }

    // Fetch rooms
    $rooms = $wpdb->get_results($wpdb->prepare(
        "SELECT r.*, f.floor_number 
         FROM $table_rooms r 
         JOIN $table_floors f ON r.floor_id = f.id 
         WHERE r.hotel_id = %d AND r.is_available = %d 
         ORDER BY f.floor_number, r.room_number",
        $hotel_id, 1
    ));
    if ($wpdb->last_error) {
        error_log("Error fetching rooms for hotel_id: $hotel_id - " . $wpdb->last_error);
        return '<div class="hbp-error">Error: Unable to fetch room data. Please contact support.</div>';
    }

    // Get WordPress current user
    $wp_user = wp_get_current_user();
    $is_logged_in = is_user_logged_in();
    $user_id = $is_logged_in ? $wp_user->ID : 0;
    $user_name = $is_logged_in ? $wp_user->display_name : '';
    $user_email = $is_logged_in ? $wp_user->user_email : '';
    $user_phone = $is_logged_in ? get_user_meta($wp_user->ID, 'phone', true) : '';

    // Log user authentication status
    error_log("User authentication status - is_logged_in: " . ($is_logged_in ? 'true' : 'false') . ", user_id: $user_id, user_name: $user_name, user_email: $user_email");

    // Redirect URL for non-logged-in users
    $login_url = esc_url(add_query_arg(
        ['redirect_to' => urlencode(get_permalink() ?: home_url())],
        home_url('/hbp_login')
    ));

    // Prepare rooms data for JavaScript
    $rooms_data = array_map(function($room) {
        return [
            'id' => (int)$room->id,
            'floor_id' => (int)$room->floor_id,
            'room_number' => esc_js($room->room_number),
            'floor_number' => (int)$room->floor_number,
            'yearly_price' => (float)$room->yearly_price,
            'monthly_price' => (float)$room->monthly_price,
            'daily_price' => (float)$room->daily_price
        ];
    }, $rooms);

    // Get theme color
    $theme_color = get_option('hbp_theme_color', '#28a745');

    // Start output
    $output = '<div class="hbp-hotel-detail">';
    $output .= '<style>
        .hbp-hotel-detail { max-width: 1200px; margin: 0 auto; padding: 20px; }
        .hbp-error { background: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; text-align: center; }
        .hbp-hotel-thumbnail { width: 100%; max-height: 400px; object-fit: cover; border-radius: 8px; margin-bottom: 20px; }
        .hbp-hotel-gallery { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 20px; }
        .hbp-gallery-image { width: 150px; height: 100px; object-fit: cover; border-radius: 6px; }
        .hbp-hotel-description { margin-bottom: 30px; color: #333; line-height: 1.6; }
        .hbp-floor-section { margin-bottom: 20px; }
        .hbp-room-table { width: 100%; border-collapse: collapse; background: white; box-shadow: 0 2px 8px rgba(0,0,0,0.1); border-radius: 8px; }
        .hbp-room-table th, .hbp-room-table td { padding: 12px; border-bottom: 1px solid #f0f0f0; text-align: left; }
        .hbp-room-table th { background: '. esc_attr($theme_color) .'; color: white; }
        .hbp-room-table tr:hover { background: #f8f9fa; }
        .hbp-book-btn { background: '. esc_attr($theme_color) .'; color: white; padding: 8px 16px; border: none; border-radius: 4px; font-size: 14px; cursor: pointer; transition: background 0.3s ease; }
        .hbp-book-btn:hover { background: '. esc_attr(self::darken_color($theme_color, 0.1)) .'; }
        .hbp-book-btn:disabled { background: #bdc3c7; cursor: not-allowed; opacity: 0.6; }
        .hbp-login-notice { background: #fff3cd; color: #856404; padding: 15px; border-radius: 4px; margin-bottom: 20px; text-align: center; }
        .hbp-login-notice a { color: #007bff; text-decoration: underline; }
        .hbp-booking-popup { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); display: none; justify-content: center; align-items: center; z-index: 1000; }
        .hbp-booking-content { background: white; padding: 30px; border-radius: 8px; max-width: 600px; width: 90%; max-height: 90vh; overflow-y: auto; box-shadow: 0 4px 16px rgba(0,0,0,0.2); position: relative; }
        .hbp-booking-close { position: absolute; top: 10px; right: 15px; font-size: 24px; cursor: pointer; color: #333; }
        .hbp-booking-form h3 { margin: 0 0 20px; font-size: 24px; color: #333; text-align: center; }
        .hbp-booking-form label { display: block; margin-bottom: 5px; font-weight: 600; color: #333; }
        .hbp-booking-form input, .hbp-booking-form select { width: 100%; padding: 10px; margin-bottom: 15px; border: 1px solid #e1e5e9; border-radius: 4px; font-size: 14px; box-sizing: border-box; }
        .hbp-booking-form input[readonly] { background: #f8f9fa; cursor: not-allowed; }
        .hbp-booking-form input:focus, .hbp-booking-form select:focus { border-color: '. esc_attr($theme_color) .'; outline: none; }
        .hbp-field-error { color: #dc3545; font-size: 12px; margin-top: -10px; margin-bottom: 10px; }
        .hbp-message { padding: 10px; margin-bottom: 15px; border-radius: 4px; text-align: center; }
        .hbp-message.hbp-success { background: #dff0d8; color: #3c763d; }
        .hbp-message.hbp-error { background: #f2dede; color: #a94442; }
        .hbp-book-btn.loading { position: relative; color: transparent; }
        .hbp-book-btn.loading::after { content: ""; position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 16px; height: 16px; border: 2px solid #ffffff; border-top: 2px solid transparent; border-radius: 50%; animation: spin 1s linear infinite; }
        @keyframes spin { 0% { transform: translate(-50%, -50%) rotate(0deg); } 100% { transform: translate(-50%, -50%) rotate(360deg); } }
        @media (max-width: 768px) {
            .hbp-booking-content { padding: 20px; width: 95%; }
            .hbp-room-table { font-size: 12px; }
            .hbp-room-table th, .hbp-room-table td { padding: 8px; }
        }
        @keyframes popIn { 0% { opacity: 0; transform: scale(0.8); } 100% { opacity: 1; transform: scale(1); } }
        .hbp-booking-popup { backdrop-filter: blur(3px); animation: popIn 0.3s ease-out; }
    </style>';

    // Hotel details
    $output .= '<h2>' . esc_html($hotel->name) . '</h2>';
    if (!empty($hotel->thumbnail)) {
        $output .= '<img src="' . esc_url($hotel->thumbnail) . '" alt="' . esc_attr($hotel->name) . '" class="hbp-hotel-thumbnail">';
    }
    if (!empty($hotel->gallery)) {
        $output .= '<div class="hbp-hotel-gallery">';
        foreach (explode(',', $hotel->gallery) as $url) {
            if (!empty($url)) {
                $output .= '<img src="' . esc_url($url) . '" alt="Gallery Image" class="hbp-gallery-image">';
            }
        }
        $output .= '</div>';
    }
    $output .= '<div class="hbp-hotel-description">' . wp_kses_post($hotel->description ?: 'No description available') . '</div>';

    // Login notice for non-logged-in users
    if (!$is_logged_in) {
        $output .= '<div class="hbp-login-notice"><p>Please <a href="' . $login_url . '">login</a> to book a room.</p></div>';
    }

    // Available rooms
    $output .= '<h3>Available Rooms</h3>';
    if (empty($floors) || empty($rooms)) {
        $output .= '<p>No rooms available for this hotel.</p>';
    } else {
        foreach ($floors as $floor) {
            $output .= '<div class="hbp-floor-section">';
            $output .= '<h4>Floor ' . esc_html($floor->floor_number) . ' (Available Rooms: ' . esc_html($floor->available_rooms) . ')</h4>';
            $output .= '<table class="hbp-room-table">';
            $output .= '<thead><tr><th>Room Number</th><th>Yearly Price</th><th>Monthly Price</th><th>Daily Price</th><th>Action</th></tr></thead>';
            $output .= '<tbody>';
            foreach ($rooms as $room) {
                if ($room->floor_id == $floor->id) {
                    $output .= '<tr>';
                    $output .= '<td>' . esc_html($room->room_number) . '</td>';
                    $output .= '<td>₹' . esc_html(number_format($room->yearly_price, 2)) . '</td>';
                    $output .= '<td>₹' . esc_html(number_format($room->monthly_price, 2)) . '</td>';
                    $output .= '<td>₹' . esc_html(number_format($room->daily_price, 2)) . '</td>';
                    $output .= '<td><button type="button" class="hbp-book-btn" data-room-id="' . esc_attr($room->id) . '" data-floor-id="' . esc_attr($room->floor_id) . '"';
                    $output .= ' data-yearly-price="' . esc_attr($room->yearly_price) . '" data-monthly-price="' . esc_attr($room->monthly_price) . '" data-daily-price="' . esc_attr($room->daily_price) . '"';
                    if (!$is_logged_in) {
                        $output .= ' data-login-required="true"';
                    }
                    $output .= '>Book Now</button></td>';
                    $output .= '</tr>';
                }
            }
            $output .= '</tbody></table></div>';
        }
    }

    // Booking popup for logged-in users
    if ($is_logged_in) {
        $output .= '<div class="hbp-booking-popup" id="hbp-booking-popup">';
        $output .= '<div class="hbp-booking-content">';
        $output .= '<span class="hbp-booking-close" onclick="document.getElementById(\'hbp-booking-popup\').style.display=\'none\';">×</span>';
        $output .= '<form id="hbp-booking-form" class="hbp-booking-form">';
        $output .= '<h3>Book ' . esc_html($hotel->name) . '</h3>';
        $output .= '<input type="hidden" name="hbp_hotel_id" id="hbp_hotel_id" value="' . esc_attr($hotel_id) . '">';
        $output .= '<input type="hidden" name="hbp_user_id" id="hbp_user_id" value="' . esc_attr($user_id) . '">';
        $output .= '<input type="hidden" name="hbp_floor_id" id="hbp_floor_id">';
        $output .= '<input type="hidden" name="hbp_room_id" id="hbp_room_id">';
        $output .= '<input type="hidden" name="nonce" id="hbp_booking_nonce" value="' . esc_attr(wp_create_nonce('hbp_book_room')) . '">';
        $output .= '<label for="package_type">Select Package</label>';
        $output .= '<select name="package_type" id="package_type" required>';
        $output .= '<option value="">Select a package</option><option value="yearly">Yearly</option><option value="monthly">Monthly</option><option value="daily">Daily</option>';
        $output .= '</select>';
        $output .= '<label for="check_in">Check-In Date</label>';
        $output .= '<input type="date" id="check_in" name="check_in" required>';
        $output .= '<label for="check_out">Check-Out Date</label>';
        $output .= '<input type="date" id="check_out" name="check_out" required>';
        $output .= '<label for="user_name">Name</label>';
        $output .= '<input type="text" id="user_name" name="user_name" value="' . esc_attr($user_name) . '" readonly required>';
        $output .= '<label for="user_email">Email</label>';
        $output .= '<input type="email" id="user_email" name="user_email" value="' . esc_attr($user_email) . '" readonly required>';
        $output .= '<label for="user_phone">Phone</label>';
        $output .= '<input type="tel" id="user_phone" name="user_phone" value="' . esc_attr($user_phone) . '" readonly required>';
        $output .= '<div id="balance_display">Total Cost: ₹0.00</div>';
        $output .= '<button type="submit" class="hbp-book-btn">Add to Cart</button>';
        $output .= '</form></div></div>';
    }

    // JavaScript for interactivity
    $output .= '<script>';
    $output .= '(function() {';
    $output .= 'document.addEventListener("DOMContentLoaded", function() {';
    $output .= 'try {';
    $output .= 'const bookButtons = document.querySelectorAll(".hbp-book-btn:not([type=\"submit\"])");';
    $output .= 'const bookingPopup = document.getElementById("hbp-booking-popup");';
    $output .= 'const bookingForm = document.getElementById("hbp-booking-form");';
    $output .= 'const floorIdInput = document.getElementById("hbp_floor_id");';
    $output .= 'const roomIdInput = document.getElementById("hbp_room_id");';
    $output .= 'const packageSelect = document.getElementById("package_type");';
    $output .= 'const checkInInput = document.getElementById("check_in");';
    $output .= 'const checkOutInput = document.getElementById("check_out");';
    $output .= 'const userNameInput = document.getElementById("user_name");';
    $output .= 'const userEmailInput = document.getElementById("user_email");';
    $output .= 'const userPhoneInput = document.getElementById("user_phone");';
    $output .= 'const balanceDisplay = document.getElementById("balance_display");';
    $output .= 'const isLoggedIn = ' . ($is_logged_in ? 'true' : 'false') . ';';
    $output .= 'const loginUrl = "' . esc_js($login_url) . '";';
    $output .= 'const roomsData = ' . wp_json_encode($rooms_data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ';';

    $output .= 'function showFieldError(input, message) {';
    $output .= 'const errorDiv = document.createElement("div");';
    $output .= 'errorDiv.className = "hbp-field-error";';
    $output .= 'errorDiv.textContent = message;';
    $output .= 'input.parentNode.appendChild(errorDiv);';
    $output .= 'input.style.borderColor = "#dc3545";';
    $output .= '}';

    $output .= 'function clearFieldErrors() {';
    $output .= 'document.querySelectorAll(".hbp-field-error").forEach(e => e.remove());';
    $output .= 'if (bookingForm) bookingForm.querySelectorAll("input, select").forEach(input => input.style.borderColor = "#e1e5e9");';
    $output .= '}';

    $output .= 'function displayMessage(container, message, type) {';
    $output .= 'const messageDiv = document.createElement("div");';
    $output .= 'messageDiv.className = `hbp-message hbp-${type}`;';
    $output .= 'messageDiv.textContent = message;';
    $output .= 'container.prepend(messageDiv);';
    $output .= 'setTimeout(() => messageDiv.remove(), 5000);';
    $output .= '}';

    $output .= 'function updateBalance() {';
    $output .= 'if (!bookingForm) return;';
    $output .= 'const roomId = roomIdInput.value;';
    $output .= 'const packageType = packageSelect.value;';
    $output .= 'const checkIn = new Date(checkInInput.value);';
    $output .= 'const checkOut = new Date(checkOutInput.value);';
    $output .= 'const submitBtn = bookingForm.querySelector(".hbp-book-btn");';
    $output .= 'let balance = 0;';
    $output .= 'if (roomId && packageType && checkIn && checkOut && checkOut > checkIn) {';
    $output .= 'const room = roomsData.find(r => r.id == roomId);';
    $output .= 'if (room) {';
    $output .= 'const days = Math.ceil((checkOut - checkIn) / (1000 * 60 * 60 * 24));';
    $output .= 'if (packageType === "yearly" && days < 365) {';
    $output .= 'displayMessage(bookingForm, "Yearly package requires at least 365 days.", "error");';
    $output .= 'submitBtn.disabled = true;';
    $output .= 'balanceDisplay.textContent = "Total Cost: ₹0.00";';
    $output .= 'return;';
    $output .= '} else if (packageType === "monthly" && days < 30) {';
    $output .= 'displayMessage(bookingForm, "Monthly package requires at least 30 days.", "error");';
    $output .= 'submitBtn.disabled = true;';
    $output .= 'balanceDisplay.textContent = "Total Cost: ₹0.00";';
    $output .= 'return;';
    $output .= '}';
    $output .= 'balance = packageType === "yearly" ? room.yearly_price * Math.floor(days / 365) + (room.yearly_price / 365 * (days % 365)) :';
    $output .= 'packageType === "monthly" ? room.monthly_price * Math.floor(days / 30) + (room.monthly_price / 30 * (days % 30)) :';
    $output .= 'room.daily_price * days;';
    $output .= 'submitBtn.disabled = false;';
    $output .= '} else {';
    $output .= 'submitBtn.disabled = true;';
    $output .= '}';
    $output .= '} else {';
    $output .= 'submitBtn.disabled = true;';
    $output .= '}';
    $output .= 'balanceDisplay.textContent = `Total Cost: ₹${balance.toFixed(2)}`;';
    $output .= '}';

    $output .= 'function validateForm() {';
    $output .= 'if (!bookingForm) return false;';
    $output .= 'clearFieldErrors();';
    $output .= 'let isValid = true;';
    $output .= 'const inputs = bookingForm.querySelectorAll("input[required]:not([readonly]), select[required]");';
    $output .= 'inputs.forEach(input => {';
    $output .= 'if (!input.value.trim()) {';
    $output .= 'showFieldError(input, `${input.name.replace("_", " ").replace("hbp ", "")} is required`);';
    $output .= 'isValid = false;';
    $output .= '} else if (input.name === "user_email" && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(input.value)) {';
    $output .= 'showFieldError(input, "Invalid email format");';
    $output .= 'isValid = false;';
    $output .= '} else if (input.name === "user_phone" && !/^\+?[\d\s\-\(\)]{10,}$/.test(input.value)) {';
    $output .= 'showFieldError(input, "Invalid phone number");';
    $output .= 'isValid = false;';
    $output .= '}';
    $output .= '});';
    $output .= 'const checkIn = new Date(checkInInput.value);';
    $output .= 'const checkOut = new Date(checkOutInput.value);';
    $output .= 'if (checkIn && checkOut && checkOut <= checkIn) {';
    $output .= 'showFieldError(checkOutInput, "Check-out must be after check-in");';
    $output .= 'isValid = false;';
    $output .= '}';
    $output .= 'return isValid;';
    $output .= '}';

    $output .= 'bookButtons.forEach(button => {';
    $output .= 'button.addEventListener("click", function() {';
    $output .= 'if (!isLoggedIn) {';
    $output .= 'window.location.href = loginUrl;';
    $output .= 'return;';
    $output .= '}';
    $output .= 'try {';
    $output .= 'floorIdInput.value = this.getAttribute("data-floor-id") || "";';
    $output .= 'roomIdInput.value = this.getAttribute("data-room-id") || "";';
    $output .= 'bookingForm.reset();';
    $output .= 'userNameInput.value = "' . esc_js($user_name) . '";';
    $output .= 'userEmailInput.value = "' . esc_js($user_email) . '";';
    $output .= 'userPhoneInput.value = "' . esc_js($user_phone) . '";';
    $output .= 'floorIdInput.value = this.getAttribute("data-floor-id") || "";';
    $output .= 'roomIdInput.value = this.getAttribute("data-room-id") || "";';
    $output .= 'bookingPopup.style.display = "flex";';
    $output .= 'updateBalance();';
    $output .= '} catch (e) {';
    $output .= 'console.error("Error opening booking popup:", e);';
    $output .= '}';
    $output .= '});';
    $output .= '});';

    $output .= 'if (bookingForm) {';
    $output .= 'packageSelect.addEventListener("change", updateBalance);';
    $output .= 'checkInInput.addEventListener("change", updateBalance);';
    $output .= 'checkOutInput.addEventListener("change", updateBalance);';
    $output .= 'bookingForm.addEventListener("submit", function(e) {';
    $output .= 'e.preventDefault();';
    $output .= 'if (!validateForm()) {';
    $output .= 'displayMessage(bookingForm, "Please correct the errors in the form.", "error");';
    $output .= 'return;';
    $output .= '}';
    $output .= 'const submitBtn = bookingForm.querySelector(".hbp-book-btn");';
    $output .= 'submitBtn.disabled = true;';
    $output .= 'submitBtn.classList.add("loading");';
    $output .= 'const formData = new FormData(bookingForm);';
    $output .= 'formData.append("action", "hbp_booking");';
    $output .= 'formData.append("total_cost", balanceDisplay.textContent.replace("Total Cost: ₹", ""));';
    $output .= 'fetch("' . esc_url(admin_url('admin-ajax.php')) . '", {';
    $output .= 'method: "POST",';
    $output .= 'body: formData,';
    $output .= 'credentials: "same-origin",';
    $output .= 'headers: { "Cache-Control": "no-cache" }';
    $output .= '})';
    $output .= '.then(response => {';
    $output .= 'if (!response.ok) {';
    $output .= 'throw new Error("Network response was not ok: " + response.statusText);';
    $output .= '}';
    $output .= 'return response.json();';
    $output .= '})';
    $output .= '.then(data => {';
    $output .= 'if (data.success) {';
    $output .= 'displayMessage(bookingForm, "Booking added to cart! Redirecting to checkout...", "success");';
    $output .= 'setTimeout(() => window.location.href = data.data.checkout_url, 2000);';
    $output .= '} else {';
    $output .= 'displayMessage(bookingForm, data.data?.message || "Booking failed.", "error");';
    $output .= 'console.log("AJAX Response:", data);';
    $output .= '}';
    $output .= '})';
    $output .= '.catch(error => {';
    $output .= 'console.error("Booking error:", error);';
    $output .= 'displayMessage(bookingForm, "An error occurred: " + error.message, "error");';
    $output .= '})';
    $output .= '.finally(() => {';
    $output .= 'submitBtn.disabled = false;';
    $output .= 'submitBtn.classList.remove("loading");';
    $output .= '});';
    $output .= '});';
    $output .= 'bookingPopup.addEventListener("click", e => { if (e.target === bookingPopup) bookingPopup.style.display = "none"; });';
    $output .= 'const today = new Date().toISOString().split("T")[0];';
    $output .= 'checkInInput.min = today;';
    $output .= 'checkInInput.addEventListener("change", function() {';
    $output .= 'try {';
    $output .= 'const checkInDate = new Date(this.value);';
    $output .= 'const nextDay = new Date(checkInDate);';
    $output .= 'nextDay.setDate(checkInDate.getDate() + 1);';
    $output .= 'checkOutInput.min = nextDay.toISOString().split("T")[0];';
    $output .= 'if (checkOutInput.value && new Date(checkOutInput.value) <= checkInDate) {';
    $output .= 'checkOutInput.value = "";';
    $output .= '}';
    $output .= 'updateBalance();';
    $output .= '} catch (e) {';
    $output .= 'console.error("Error updating check-in date:", e);';
    $output .= '}';
    $output .= '});';
    $output .= '}';
    $output .= '} catch (e) {';
    $output .= 'console.error("Hotel Booking Shortcode Error:", e);';
    $output .= '}';
    $output .= '});';
    $output .= '})();';
    $output .= '</script>';

    $output .= '</div>';

    // Log successful rendering
    error_log("hotel_detail_shortcode rendered successfully for hotel_id: $hotel_id");
    return $output;
}





    /**
     * Sync hotel to WooCommerce product
     */
    public static function sync_hotel_to_wc_product($hotel_id) {
        global $wpdb;
        $table_hotels = $wpdb->prefix . 'hbp_hotels';
        $table_floors = $wpdb->prefix . 'hbp_floors';
        $table_rooms = $wpdb->prefix . 'hbp_rooms';
        $transient_key = 'hbp_hotel_sync_' . $hotel_id;

        // Check cache
        $cached_product_id = get_transient($transient_key);
        if ($cached_product_id !== false) {
            error_log('Hotel Booking Plugin: Using cached product ID ' . $cached_product_id . ' for hotel ID ' . $hotel_id);
            return $cached_product_id;
        }

        // Check if WooCommerce is active
        if (!class_exists('WooCommerce') || !class_exists('WC_Product_Simple')) {
            error_log('Hotel Booking Plugin: WooCommerce not active or WC_Product_Simple not found for hotel ID ' . $hotel_id);
            return false;
        }

        // Verify wc_product_id column exists
        $column_exists = $wpdb->get_results("SHOW COLUMNS FROM $table_hotels LIKE 'wc_product_id'");
        if (empty($column_exists)) {
            error_log('Hotel Booking Plugin: wc_product_id column missing in hbp_hotels table for hotel ID ' . $hotel_id);
            return false;
        }

        // Fetch hotel data
        $hotel = $wpdb->get_row($wpdb->prepare(
            "SELECT id, name, description, thumbnail, gallery, wc_product_id
             FROM $table_hotels
             WHERE id = %d",
            $hotel_id
        ));

        if (!$hotel) {
            error_log('Hotel Booking Plugin: Hotel sync failed - Hotel ID ' . $hotel_id . ' not found in database');
            return false;
        }

        // Fetch floor and room data
        $floors = $wpdb->get_results($wpdb->prepare(
            "SELECT floor_number, total_rooms, available_rooms
             FROM $table_floors
             WHERE hotel_id = %d
             ORDER BY floor_number",
            $hotel_id
        ));

        $rooms = $wpdb->get_results($wpdb->prepare(
            "SELECT room_number, yearly_price, monthly_price, daily_price, is_available
             FROM $table_rooms
             WHERE hotel_id = %d
             ORDER BY floor_id, room_number",
            $hotel_id
        ));

        // Check for floors and rooms
        if (empty($floors)) {
            error_log('Hotel Booking Plugin: No floors found for hotel ID ' . $hotel_id);
            return false;
        }
        if (empty($rooms)) {
            error_log('Hotel Booking Plugin: No rooms found for hotel ID ' . $hotel_id);
            return false;
        }

        // Calculate total and available rooms
        $total_rooms = array_sum(array_column($floors, 'total_rooms'));
        $available_rooms = array_sum(array_column($floors, 'available_rooms'));
        $min_daily_price = null;
        $pricing_summary = '';

        foreach ($rooms as $room) {
            if ($room->is_available) {
                $min_daily_price = is_null($min_daily_price) ? $room->daily_price : min($min_daily_price, $room->daily_price);
            }
            $pricing_summary .= sprintf(
                'Room %d: Yearly ₹%s, Monthly ₹%s, Daily ₹%s%s',
                $room->room_number,
                number_format($room->yearly_price, 2),
                number_format($room->monthly_price, 2),
                number_format($room->daily_price, 2),
                $room->is_available ? '' : ' (Unavailable)'
            ) . '; ';
        }

        // Set default price if no available rooms
        $min_daily_price = $min_daily_price ?? 0;

        // Prepare product description
        $description = wp_kses_post($hotel->description) . "\n\n";
        $description .= sprintf(
            "Hotel Features:\n- Total Floors: %d\n- Total Rooms: %d\n- Available Rooms: %d\n\nRoom Pricing:\n%s",
            count($floors),
            $total_rooms,
            $available_rooms,
            rtrim($pricing_summary, '; ')
        );

        // If already synced, verify product exists
        if ($hotel->wc_product_id) {
            $product = wc_get_product($hotel->wc_product_id);
            if ($product && $product->get_type() === 'simple') {
                // Update existing product
                try {
                    $product->set_name($hotel->name);
                    $product->set_description($description);
                    $product->set_regular_price($min_daily_price);
                    $product->set_manage_stock(false); // Disable stock management
                    $product->set_sku('HBP_HOTEL_' . $hotel->id . '_' . time());
                    $product->set_status('publish'); // Always publish

                    // Handle thumbnail
                    $image_id = 0;
                    if ($hotel->thumbnail) {
                        $attachment_id = attachment_url_to_postid($hotel->thumbnail);
                        if ($attachment_id) {
                            $image_id = $attachment_id;
                        } else {
                            error_log('Hotel Booking Plugin: Invalid thumbnail URL for hotel ID ' . $hotel_id . ': ' . $hotel->thumbnail);
                        }
                    }
                    $product->set_image_id($image_id);

                    // Handle gallery images
                    $gallery_ids = [];
                    if ($hotel->gallery) {
                        $gallery_urls = explode(',', $hotel->gallery);
                        foreach ($gallery_urls as $url) {
                            $attachment_id = attachment_url_to_postid($url);
                            if ($attachment_id) {
                                $gallery_ids[] = $attachment_id;
                            } else {
                                error_log('Hotel Booking Plugin: Invalid gallery image URL for hotel ID ' . $hotel_id . ': ' . $url);
                            }
                        }
                    }
                    $product->set_gallery_image_ids($gallery_ids);

                    // Update meta
                    update_post_meta($hotel->wc_product_id, '_hbp_hotel_id', $hotel->id);
                    update_post_meta($hotel->wc_product_id, '_total_floors', count($floors));
                    update_post_meta($hotel->wc_product_id, '_total_rooms', $total_rooms);
                    update_post_meta($hotel->wc_product_id, '_available_rooms', $available_rooms);

                    $product->save();
                    set_transient($transient_key, $hotel->wc_product_id, DAY_IN_SECONDS);
                    error_log('Hotel Booking Plugin: Updated existing product ID ' . $hotel->wc_product_id . ' for hotel ID ' . $hotel_id . ' with stock management disabled');
                    return $hotel->wc_product_id;
                } catch (Exception $e) {
                    error_log('Hotel Booking Plugin: Failed to update product ID ' . $hotel->wc_product_id . ' for hotel ID ' . $hotel_id . ' - ' . $e->getMessage());
                    // Clear invalid wc_product_id
                    $wpdb->update($table_hotels, ['wc_product_id' => null], ['id' => $hotel_id], ['%d'], ['%d']);
                }
            } else {
                error_log('Hotel Booking Plugin: Invalid or missing product for wc_product_id ' . $hotel->wc_product_id . ' for hotel ID ' . $hotel_id);
                // Clear invalid wc_product_id
                $wpdb->update($table_hotels, ['wc_product_id' => null], ['id' => $hotel_id], ['%d'], ['%d']);
            }
        }

        // Create new WooCommerce product
        try {
            $product = new WC_Product_Simple();
            $product->set_name($hotel->name);
            $product->set_description($description);
            $product->set_regular_price($min_daily_price);
            $product->set_manage_stock(false); // Disable stock management
            $product->set_sku('HBP_HOTEL_' . $hotel->id . '_' . time());
            $product->set_status('publish'); // Always publish

            // Handle thumbnail
            $image_id = 0;
            if ($hotel->thumbnail) {
                $attachment_id = attachment_url_to_postid($hotel->thumbnail);
                if ($attachment_id) {
                    $image_id = $attachment_id;
                } else {
                    error_log('Hotel Booking Plugin: Invalid thumbnail URL for hotel ID ' . $hotel_id . ': ' . $hotel->thumbnail);
                }
            }
            $product->set_image_id($image_id);

            // Handle gallery images
            $gallery_ids = [];
            if ($hotel->gallery) {
                $gallery_urls = explode(',', $hotel->gallery);
                foreach ($gallery_urls as $url) {
                    $attachment_id = attachment_url_to_postid($url);
                    if ($attachment_id) {
                        $gallery_ids[] = $attachment_id;
                    } else {
                        error_log('Hotel Booking Plugin: Invalid gallery image URL for hotel ID ' . $hotel_id . ': ' . $url);
                    }
                }
            }
            $product->set_gallery_image_ids($gallery_ids);

            $product_id = $product->save();
            if (!$product_id) {
                error_log('Hotel Booking Plugin: Failed to create WooCommerce product for hotel ID ' . $hotel_id);
                return false;
            }

            // Update meta
            update_post_meta($product_id, '_hbp_hotel_id', $hotel->id);
            update_post_meta($product_id, '_total_floors', count($floors));
            update_post_meta($product_id, '_total_rooms', $total_rooms);
            update_post_meta($product_id, '_available_rooms', $available_rooms);

            // Update hbp_hotels with wc_product_id
            $result = $wpdb->update($table_hotels, ['wc_product_id' => $product_id], ['id' => $hotel_id], ['%d'], ['%d']);
            if ($result === false) {
                error_log('Hotel Booking Plugin: Failed to update wc_product_id for hotel ID ' . $hotel_id . ' - ' . $wpdb->last_error);
                return false;
            }

            set_transient($transient_key, $product_id, DAY_IN_SECONDS);
            error_log('Hotel Booking Plugin: Created and synced product ID ' . $product_id . ' for hotel ID ' . $hotel_id . ' with stock management disabled');
            return $product_id;
        } catch (Exception $e) {
            error_log('Hotel Booking Plugin: Exception while creating product for hotel ID ' . $hotel_id . ' - ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Example hbp_booking_handler (unchanged)
     */
    public static function hbp_booking_handler() {
        check_ajax_referer('hbp_book_room', 'nonce');

        $response = ['success' => false, 'data' => ['message' => 'Unknown error']];

        // Validate required fields
        $required_fields = ['hbp_hotel_id', 'hbp_room_id', 'hbp_user_id', 'package_type', 'check_in', 'check_out', 'total_cost'];
        foreach ($required_fields as $field) {
            if (!isset($_POST[$field]) || empty(trim($_POST[$field]))) {
                $response['data']['message'] = 'Missing or invalid field: ' . esc_html($field);
                error_log('Hotel Booking Plugin: Missing or invalid field ' . $field . ' in hbp_booking_handler');
                wp_send_json($response);
                wp_die();
            }
        }

        if (!is_user_logged_in()) {
            $response['data']['message'] = 'User not logged in';
            error_log('Hotel Booking Plugin: User not logged in in hbp_booking_handler');
            wp_send_json($response);
            wp_die();
        }

        global $wpdb;
        $table_booking = $wpdb->prefix . 'hbp_booking';
        $table_hotels = $wpdb->prefix . 'hbp_hotels';
        $table_rooms = $wpdb->prefix . 'hbp_rooms';

        $hotel_id = intval($_POST['hbp_hotel_id']);
        $room_id = intval($_POST['hbp_room_id']);
        $user_id = intval($_POST['hbp_user_id']);
        $floor_id = isset($_POST['hbp_floor_id']) ? intval($_POST['hbp_floor_id']) : 0;
        $package_type = sanitize_text_field($_POST['package_type']);
        $check_in = sanitize_text_field($_POST['check_in']);
        $check_out = sanitize_text_field($_POST['check_out']);
        $total_cost = floatval($_POST['total_cost']);

        // Validate date format and ensure check_out is after check_in
        $check_in_date = DateTime::createFromFormat('Y-m-d', $check_in);
        $check_out_date = DateTime::createFromFormat('Y-m-d', $check_out);
        if (!$check_in_date || !$check_out_date || $check_out_date <= $check_in_date) {
            $response['data']['message'] = 'Invalid check-in or check-out date';
            error_log('Hotel Booking Plugin: Invalid dates in hbp_booking_handler - check_in: ' . $check_in . ', check_out: ' . $check_out);
            wp_send_json($response);
            wp_die();
        }

        // Validate room availability
        $room = $wpdb->get_row($wpdb->prepare(
            "SELECT id, is_available FROM $table_rooms WHERE id = %d AND hotel_id = %d AND floor_id = %d",
            $room_id, $hotel_id, $floor_id
        ));
        if (!$room || !$room->is_available) {
            $response['data']['message'] = 'Room is not available';
            error_log('Hotel Booking Plugin: Room not available for room_id: ' . $room_id . ', hotel_id: ' . $hotel_id);
            wp_send_json($response);
            wp_die();
        }

        // Check for date conflicts with existing bookings
        $existing_booking = $wpdb->get_row($wpdb->prepare(
            "SELECT id, check_in, check_out 
             FROM $table_booking 
             WHERE room_id = %d 
             AND status IN ('pending', 'confirmed') 
             AND (
                 (%s <= check_out AND %s >= check_in)
             )",
            $room_id,
            $check_in,
            $check_out
        ));
        if ($existing_booking) {
            $response['data']['message'] = 'This room is already booked for the selected dates. Please choose another date or book a different room.';
            error_log('Hotel Booking Plugin: Date conflict for room_id ' . $room_id . ' - check_in: ' . $check_in . ', check_out: ' . $check_out . ', existing booking ID: ' . $existing_booking->id);
            wp_send_json($response);
            wp_die();
        }

        // Ensure WooCommerce is active
        if (!class_exists('WooCommerce') || !WC()->cart) {
            $response['data']['message'] = 'WooCommerce is not active or cart is not initialized';
            error_log('Hotel Booking Plugin: WooCommerce not active or cart not initialized in hbp_booking_handler');
            wp_send_json($response);
            wp_die();
        }

        // Initialize WooCommerce session if not started
        if (!WC()->session->has_session()) {
            WC()->session->set_customer_session_cookie(true);
            error_log('Hotel Booking Plugin: Initialized WooCommerce session in hbp_booking_handler');
        }

        // Insert booking into database
        $result = $wpdb->insert($table_booking, [
            'hotel_id' => $hotel_id,
            'room_id' => $room_id,
            'user_id' => $user_id,
            'floor_id' => $floor_id,
            'package_type' => $package_type,
            'check_in' => $check_in,
            'check_out' => $check_out,
            'total_cost' => $total_cost,
            'status' => 'pending',
            'created_at' => current_time('mysql')
        ]);

        if ($result === false) {
            $response['data']['message'] = 'Failed to create booking: ' . $wpdb->last_error;
            error_log("Hotel Booking Plugin: Failed to create booking for hotel_id $hotel_id: " . $wpdb->last_error);
            wp_send_json($response);
            wp_die();
        }

        $booking_id = $wpdb->insert_id;

        // Fetch hotel to get wc_product_id
        $hotel = $wpdb->get_row($wpdb->prepare("SELECT wc_product_id FROM $table_hotels WHERE id = %d", $hotel_id));
        if (!$hotel || !$hotel->wc_product_id) {
            // Attempt to resync hotel with WooCommerce
            error_log("hbp_booking_handler: No valid wc_product_id found, attempting resync for hotel_id $hotel_id");
            $new_product_id = self::sync_hotel_to_wc_product($hotel_id);
            if (!$new_product_id) {
                $response['data']['message'] = 'Failed to synchronize hotel with WooCommerce product';
                error_log("hbp_booking_handler: Sync failed for hotel_id $hotel_id");
                wp_send_json($response);
                wp_die();
            }
            $hotel->wc_product_id = $new_product_id;
        }

        $product = wc_get_product($hotel->wc_product_id);
        if (!$product || $product->get_type() !== 'simple') {
            $response['data']['message'] = 'Invalid or missing WooCommerce product for wc_product_id: ' . ($hotel->wc_product_id ?? 'NULL');
            error_log("hbp_booking_handler: Invalid product for wc_product_id: " . ($hotel->wc_product_id ?? 'NULL'));
            wp_send_json($response);
            wp_die();
        }

        // Clear cart to avoid conflicts
        WC()->cart->empty_cart();
        error_log("hbp_booking_handler: Cleared cart before adding new item for booking_id: $booking_id");

        // Add to cart with custom price and booking data
        $cart_item_data = [
            'hbp_booking_id' => $booking_id,
            'hbp_custom_price' => $total_cost,
            'hbp_package_type' => $package_type,
            'hbp_check_in' => $check_in,
            'hbp_check_out' => $check_out,
            'hbp_room_id' => $room_id,
            'hbp_floor_id' => $floor_id,
            'hbp_hotel_id' => $hotel_id
        ];

        // Validate add to cart
        $valid = apply_filters('woocommerce_add_to_cart_validation', true, $hotel->wc_product_id, 1, 0, [], $cart_item_data);
        if (!$valid) {
            $response['data']['message'] = 'Cart validation failed';
            error_log("hbp_booking_handler: Cart validation failed for product_id: " . $hotel->wc_product_id);
            wp_send_json($response);
            wp_die();
        }

        $cart_item_key = WC()->cart->add_to_cart($hotel->wc_product_id, 1, 0, [], $cart_item_data);
        if ($cart_item_key) {
            $checkout_url = wc_get_checkout_url();
            $response = ['success' => true, 'data' => ['checkout_url' => $checkout_url]];
            error_log("hbp_booking_handler: Added to cart for booking ID: $booking_id, total_cost: $total_cost, product_id: $hotel->wc_product_id, cart_item_key: $cart_item_key");
        } else {
            $response['data']['message'] = 'Failed to add booking to cart';
            error_log("hbp_booking_handler: Failed to add to cart for product_id: $hotel->wc_product_id, total_cost: $total_cost");
            wp_send_json($response);
            wp_die();
        }

        error_log('hbp_booking_handler response: ' . print_r($response, true));
        wp_send_json($response);
        wp_die();
    }

    /**
     * WooCommerce payment handler with HPOS support (unchanged)
     */
    public static function hbp_process_woocommerce_payment_handler() {
        global $wpdb;
        $table_booking = $wpdb->prefix . 'hbp_booking';
        $table_rooms = $wpdb->prefix . 'hbp_rooms';
        $table_hotels = $wpdb->prefix . 'hbp_hotels';

        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'hbp_book_room')) {
            error_log('Hotel Booking Plugin: Security check failed in hbp_process_woocommerce_payment_handler');
            wp_send_json_error(['message' => 'Security check failed'], 403);
            wp_die();
        }

        // Validate inputs
        $required_fields = ['booking_id', 'hbp_hotel_id', 'hbp_room_id', 'hbp_floor_id', 'package_type', 'check_in', 'check_out', 'total_cost'];
        foreach ($required_fields as $field) {
            if (!isset($_POST[$field]) || empty(trim($_POST[$field]))) {
                error_log('Hotel Booking Plugin: Missing or invalid field ' . $field . ' in hbp_process_woocommerce_payment_handler');
                wp_send_json_error(['message' => 'Missing or invalid field: ' . esc_html($field)], 400);
                wp_die();
            }
        }

        $booking_id = intval($_POST['booking_id']);
        $hotel_id = intval($_POST['hbp_hotel_id']);
        $room_id = intval($_POST['hbp_room_id']);
        $floor_id = intval($_POST['hbp_floor_id']);
        $package_type = sanitize_text_field($_POST['package_type']);
        $check_in = sanitize_text_field($_POST['check_in']);
        $check_out = sanitize_text_field($_POST['check_out']);
        $total_cost = floatval($_POST['total_cost']);

        // Validate date format
        $check_in_date = DateTime::createFromFormat('Y-m-d', $check_in);
        $check_out_date = DateTime::createFromFormat('Y-m-d', $check_out);
        if (!$check_in_date || !$check_out_date || $check_out_date <= $check_in_date) {
            error_log('Hotel Booking Plugin: Invalid dates in hbp_process_woocommerce_payment_handler - check_in: ' . $check_in . ', check_out: ' . $check_out);
            wp_send_json_error(['message' => 'Invalid check-in or check-out date'], 400);
            wp_die();
        }

        // Validate booking
        $booking = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_booking WHERE id = %d",
            $booking_id
        ));
        if (!$booking) {
            error_log('Hotel Booking Plugin: Booking not found for ID: ' . $booking_id);
            wp_send_json_error(['message' => 'Booking not found'], 404);
            wp_die();
        }

        // Validate hotel and product
        $hotel = $wpdb->get_row($wpdb->prepare("SELECT wc_product_id FROM $table_hotels WHERE id = %d", $hotel_id));
        if (!$hotel || !$hotel->wc_product_id) {
            // Attempt to resync hotel with WooCommerce
            error_log("hbp_process_woocommerce_payment_handler: No valid wc_product_id found, attempting resync for hotel_id $hotel_id");
            $new_product_id = self::sync_hotel_to_wc_product($hotel_id);
            if (!$new_product_id) {
                error_log("hbp_process_woocommerce_payment_handler: Sync failed for hotel_id $hotel_id");
                wp_send_json_error(['message' => 'Failed to synchronize hotel with WooCommerce product'], 404);
                wp_die();
            }
            $hotel->wc_product_id = $new_product_id;
        }

        $product = wc_get_product($hotel->wc_product_id);
        if (!$product || $product->get_type() !== 'simple') {
            error_log('Hotel Booking Plugin: Invalid product ID: ' . $hotel->wc_product_id);
            wp_send_json_error(['message' => 'Invalid product'], 400);
            wp_die();
        }

        // Validate room
        $room = $wpdb->get_row($wpdb->prepare(
            "SELECT id, is_available, yearly_price, monthly_price, daily_price FROM $table_rooms WHERE id = %d AND hotel_id = %d AND floor_id = %d",
            $room_id, $hotel_id, $floor_id
        ));
        if (!$room || !$room->is_available) {
            error_log('Hotel Booking Plugin: Invalid or unavailable room ID: ' . $room_id);
            wp_send_json_error(['message' => 'Room not available'], 400);
            wp_die();
        }

        // Check if WooCommerce is active
        if (!class_exists('WooCommerce') || !WC()->cart) {
            error_log('Hotel Booking Plugin: WooCommerce not active in hbp_process_woocommerce_payment_handler');
            wp_send_json_error(['message' => 'Payment system unavailable'], 500);
            wp_die();
        }

        // Initialize WooCommerce session if not started
        if (!WC()->session->has_session()) {
            WC()->session->set_customer_session_cookie(true);
            error_log('Hotel Booking Plugin: Initialized WooCommerce session in hbp_process_woocommerce_payment_handler');
        }

        // Clear cart to avoid conflicts
        $cart = WC()->cart;
        $cart->empty_cart();
        error_log("hbp_process_woocommerce_payment_handler: Cleared cart before adding new item for booking_id: $booking_id");

        // Add product to cart with custom price
        $cart_item_data = [
            'hbp_booking_id' => $booking_id,
            'hbp_custom_price' => $total_cost,
            'hbp_package_type' => $package_type,
            'hbp_check_in' => $check_in,
            'hbp_check_out' => $check_out,
            'hbp_room_id' => $room_id,
            'hbp_floor_id' => $floor_id,
            'hbp_hotel_id' => $hotel_id
        ];

        // Validate add to cart
        $valid = apply_filters('woocommerce_add_to_cart_validation', true, $hotel->wc_product_id, 1, 0, [], $cart_item_data);
        if (!$valid) {
            error_log('Hotel Booking Plugin: Cart validation failed for product_id: ' . $hotel->wc_product_id);
            wp_send_json_error(['message' => 'Cart validation failed'], 400);
            wp_die();
        }

        $cart_item_key = $cart->add_to_cart($hotel->wc_product_id, 1, 0, [], $cart_item_data);

        if (!$cart_item_key) {
            error_log('Hotel Booking Plugin: Failed to add product to cart for product ID: ' . $hotel->wc_product_id . ', total_cost: ' . $total_cost);
            wp_send_json_error(['message' => 'Failed to add to cart'], 500);
            wp_die();
        }

        // Get checkout URL
        $checkout_url = wc_get_checkout_url();

        error_log("Hotel Booking Plugin: Product added to cart for booking ID: $booking_id, total_cost: $total_cost, product_id: $hotel->wc_product_id, cart_item_key: $cart_item_key, redirecting to checkout: $checkout_url");

        wp_send_json_success([
            'message' => 'Product added to cart, redirecting to checkout',
            'payment_url' => $checkout_url
        ]);
        wp_die();
    }

    /**
     * Apply custom price to cart items for display (unchanged)
     */
    public static function apply_custom_cart_price($cart) {
        if (is_admin() && !defined('DOING_AJAX')) {
            return;
        }

        if (did_action('woocommerce_before_calculate_totals') >= 2) {
            return;
        }

        foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
            if (isset($cart_item['hbp_custom_price']) && floatval($cart_item['hbp_custom_price']) > 0) {
                $cart_item['data']->set_price(floatval($cart_item['hbp_custom_price']));
            }
        }
    }
    


function hbp_booking_history_shortcode($atts) {
    // Check if user is logged in
    if (!class_exists('Hotel_Booking_Auth') || !Hotel_Booking_Auth::is_user_logged_in()) {
        return '<p>Please <a href="' . home_url('/hbp_login') . '">login</a> to view your booking history.</p>';
    }
    
    $user = Hotel_Booking_Auth::get_current_user();
    
    global $wpdb;
    $table_booking = $wpdb->prefix . 'hbp_booking';
    $table_hotels = $wpdb->prefix . 'hbp_hotels';
    $table_rooms = $wpdb->prefix . 'hbp_rooms';
    
    $bookings = $wpdb->get_results($wpdb->prepare(
        "SELECT b.*, h.name as hotel_name, r.room_number 
         FROM $table_booking b 
         JOIN $table_hotels h ON b.hotel_id = h.id 
         JOIN $table_rooms r ON b.room_id = r.id 
         WHERE b.user_id = %d 
         ORDER BY b.created_at DESC",
        $user->id
    ));
    
    ob_start();
    ?>
    <div class="hbp-booking-history">
        <style>
            .hbp-booking-history {
                max-width: 1000px;
                margin: 0 auto;
                padding: 20px;
            }
            .hbp-booking-card {
                background: white;
                border-radius: 8px;
                padding: 20px;
                margin-bottom: 20px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            }
            .hbp-booking-header {
                display: flex;
                justify-content: space-between;
                align-items: center;
                margin-bottom: 15px;
            }
            .hbp-booking-id {
                font-size: 18px;
                font-weight: bold;
                color: #333;
            }
            .hbp-booking-status {
                padding: 4px 12px;
                border-radius: 20px;
                font-size: 12px;
                font-weight: bold;
                text-transform: uppercase;
            }
            .hbp-booking-status.confirmed {
                background: #d4edda;
                color: #155724;
            }
            .hbp-booking-status.pending {
                background: #fff3cd;
                color: #856404;
            }
            .hbp-booking-status.cancelled {
                background: #f8d7da;
                color: #721c24;
            }
            .hbp-booking-details {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
                gap: 15px;
                margin-bottom: 15px;
            }
            .hbp-booking-detail {
                display: flex;
                flex-direction: column;
            }
            .hbp-booking-detail strong {
                color: #333;
                margin-bottom: 5px;
            }
            .hbp-booking-detail span {
                color: #666;
            }
            .hbp-booking-cost {
                text-align: right;
                font-size: 18px;
                font-weight: bold;
                color: #e74c3c;
            }
            @media (max-width: 768px) {
                .hbp-booking-header {
                    flex-direction: column;
                    align-items: flex-start;
                    gap: 10px;
                }
                .hbp-booking-details {
                    grid-template-columns: 1fr;
                }
            }
        </style>
        
        <h2>Your Booking History</h2>
        
        <?php if (empty($bookings)): ?>
            <p>No bookings found. <a href="<?php echo home_url('/hotels'); ?>">Browse hotels</a> to make your first booking.</p>
        <?php else: ?>
            <?php foreach ($bookings as $booking): ?>
                <div class="hbp-booking-card">
                    <div class="hbp-booking-header">
                        <div class="hbp-booking-id">Booking #<?php echo $booking->id; ?></div>
                        <div class="hbp-booking-status <?php echo $booking->status; ?>">
                            <?php echo $booking->status; ?>
                        </div>
                    </div>
                    
                    <div class="hbp-booking-details">
                        <div class="hbp-booking-detail">
                            <strong>Hotel</strong>
                            <span><?php echo esc_html($booking->hotel_name); ?></span>
                        </div>
                        <div class="hbp-booking-detail">
                            <strong>Room</strong>
                            <span><?php echo esc_html($booking->room_number); ?></span>
                        </div>
                        <div class="hbp-booking-detail">
                            <strong>Package</strong>
                            <span><?php echo ucfirst($booking->package_type); ?></span>
                        </div>
                        <div class="hbp-booking-detail">
                            <strong>Check-in</strong>
                            <span><?php echo date('M d, Y', strtotime($booking->check_in)); ?></span>
                        </div>
                        <div class="hbp-booking-detail">
                            <strong>Check-out</strong>
                            <span><?php echo date('M d, Y', strtotime($booking->check_out)); ?></span>
                        </div>
                        <div class="hbp-booking-detail">
                            <strong>Booked on</strong>
                            <span><?php echo date('M d, Y', strtotime($booking->created_at)); ?></span>
                        </div>
                    </div>
                    
                    <div class="hbp-booking-cost">
                        Total: ₹<?php echo number_format($booking->total_cost, 2); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php
    
    return ob_get_clean();
}
/**
 * Admin page for viewing sessions
 */
public static function sessions_page() {
    global $wpdb;
    $table_sessions = $wpdb->prefix . 'hbp_sessions';
    $table_users = $wpdb->prefix . 'hbp_users';

    // Handle delete action
    if (isset($_GET['delete_session']) && check_admin_referer('hbp_delete_session')) {
        $session_id = intval($_GET['delete_session']);
        $result = $wpdb->delete($table_sessions, ['id' => $session_id], ['%d']);
        if ($result === false) {
            echo '<div class="error"><p>Failed to delete session: ' . esc_html($wpdb->last_error) . '</p></div>';
            error_log('Hotel Booking Plugin: Failed to delete session ID ' . $session_id . ' - ' . $wpdb->last_error);
        } else {
            echo '<div class="updated"><p>Session deleted successfully!</p></div>';
        }
    }

    $sessions = $wpdb->get_results("
        SELECT s.id, s.user_id, s.token, s.expires, u.name as user_name, u.email as user_email
        FROM $table_sessions s
        LEFT JOIN $table_users u ON s.user_id = u.id
        ORDER BY s.expires DESC
    ");

    ?>
    <div class="wrap">
        <h1>Sessions</h1>
        <?php if (empty($sessions)): ?>
            <div class="notice notice-info"><p>No sessions found.</p></div>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>User ID</th>
                        <th>User Name</th>
                        <th>User Email</th>
                        <th>Session Token</th>
                        <th>Expires</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sessions as $session): ?>
                        <tr>
                            <td><?php echo esc_html($session->user_id); ?></td>
                            <td><?php echo esc_html($session->user_name ?: 'N/A'); ?></td>
                            <td><?php echo esc_html($session->user_email ?: 'N/A'); ?></td>
                            <td><?php echo esc_html($session->token); ?></td>
                            <td><?php echo esc_html($session->expires); ?></td>
                            <td>
                                <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=hbp-sessions&delete_session=' . $session->id), 'hbp_delete_session'); ?>" class="button">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
}
}

// Initialize plugin
add_action('plugins_loaded', array('Hotel_Booking_Plugin', 'init'));
register_activation_hook(__FILE__, array('Hotel_Booking_Plugin', 'install'));
?>