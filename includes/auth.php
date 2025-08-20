<?php
class Hotel_Booking_Auth {
    public static function create_plugin_pages() {
        $pages = [
            'hbp_registration' => [
                'title' => 'Registration',
                'content' => '[hbp_register_form]',
                'slug' => 'hbp_registration',
            ],
            'hbp_login' => [
                'title' => 'Login',
                'content' => '[hbp_login_form]',
                'slug' => 'hbp_login',
            ],
            'hbp_dashboard' => [
                'title' => 'Dashboard',
                'content' => '[hbp_user_dashboard]',
                'slug' => 'hbp_dashboard',
            ],
            'hbp_hotel_list' => [
                'title' => 'Hotel List',
                'content' => '[hbp_hotel_list]',
                'slug' => 'hbp_hotel_list',
            ],
        ];

        foreach ($pages as $page) {
            $existing_page = get_page_by_path($page['slug']);
            if (!$existing_page) {
                $page_id = wp_insert_post([
                    'post_title' => $page['title'],
                    'post_content' => $page['content'],
                    'post_status' => 'publish',
                    'post_type' => 'page',
                    'post_name' => $page['slug'],
                ]);

                if (is_wp_error($page_id)) {
                    error_log('Hotel Booking Plugin: Failed to create page ' . $page['title'] . ' - ' . $page_id->get_error_message());
                } else {
                    error_log('Hotel Booking Plugin: Created page ' . $page['title']);
                }
            } else {
                if (strpos($existing_page->post_content, '<!-- Dashboard content -->') !== false) {
                    wp_update_post([
                        'ID' => $existing_page->ID,
                        'post_content' => $page['content']
                    ]);
                    error_log('Hotel Booking Plugin: Updated dashboard page content');
                }
            }
        }
    }

    public function dashboard_shortcode() {
        ob_start();
        include plugin_dir_path(__FILE__) . 'dashboard.php';
        return ob_get_clean();
    }

    public function __construct() {
        add_action('wp_ajax_hbp_register', [$this, 'ajax_register']);
        add_action('wp_ajax_nopriv_hbp_register', [$this, 'ajax_register']);
        add_action('wp_ajax_hbp_login', [$this, 'ajax_login']);
        add_action('wp_ajax_nopriv_hbp_login', [$this, 'ajax_login']);
        add_action('wp_ajax_hbp_check_session', [$this, 'ajax_check_session']);
        add_action('wp_ajax_nopriv_hbp_check_session', [$this, 'ajax_check_session']);
        add_action('init', [$this, 'ensure_tables_exist']);
        add_shortcode('hbp_register_form', [$this, 'register_shortcode']);
        add_shortcode('hbp_login_form', [$this, 'login_shortcode']);
        add_shortcode('hbp_dashboard', [$this, 'dashboard_shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts']);
    }

    public function enqueue_scripts() {
        wp_enqueue_script('hbp-script', plugin_dir_url(__FILE__) . 'hbp-script.js', array('jquery'), null, true);
        wp_localize_script('hbp-script', 'hbp_auth', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'login_nonce' => wp_create_nonce('hbp_login_action'),
            'auth_nonce' => wp_create_nonce('hbp_auth_nonce')
        ));
    }

    public function ensure_tables_exist() {
        global $wpdb;

        if (!defined('ABSPATH') || !is_dir(ABSPATH)) {
            error_log('Hotel Booking Plugin: ABSPATH is not defined or invalid: ' . (defined('ABSPATH') ? ABSPATH : 'undefined'));
            return;
        }

        if (!$wpdb->check_connection()) {
            error_log('Hotel Booking Plugin: Database connection failed');
            return;
        }

        $upgrade_file = ABSPATH . 'wp-admin/includes/upgrade.php';
        if (!file_exists($upgrade_file)) {
            error_log('Hotel Booking Plugin: Cannot include upgrade.php - File not found at ' . $upgrade_file);
            if (defined('WP_ADMIN')) {
                add_action('admin_notices', function() {
                    echo '<div class="notice notice-error"><p><strong>Hotel Booking Plugin Error:</strong> Required WordPress core file (upgrade.php) is missing. Please ensure WordPress is properly installed.</p></div>';
                });
            }
            return;
        }

        require_once $upgrade_file;

        $charset_collate = $wpdb->get_charset_collate();
        $table_users = $wpdb->prefix . 'hbp_users';
        $table_sessions = $wpdb->prefix . 'hbp_sessions';

        try {
            error_log('Hotel Booking Plugin: Attempting to create tables...');

            $sql_users = "CREATE TABLE IF NOT EXISTS $table_users (
                id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                name varchar(255) NOT NULL,
                phone varchar(20) NOT NULL,
                email varchar(100) DEFAULT NULL,
                address text DEFAULT NULL,
                password varchar(255) NOT NULL,
                status ENUM('active', 'inactive') DEFAULT 'active',
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_phone (phone),
                UNIQUE KEY uk_email (email)
            ) $charset_collate;";

            dbDelta($sql_users);
            error_log('Hotel Booking Plugin: Users table creation attempted');

            $sql_sessions = "CREATE TABLE IF NOT EXISTS $table_sessions (
                id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id bigint(20) UNSIGNED NOT NULL,
                token varchar(255) NOT NULL,
                expires_at datetime NOT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_user_id (user_id)
            ) $charset_collate;";

            dbDelta($sql_sessions);
            error_log('Hotel Booking Plugin: Sessions table creation attempted');

            $users_table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_users'") === $table_users;
            $sessions_table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_sessions'") === $table_sessions;

            if (!$users_table_exists || !$sessions_table_exists) {
                throw new Exception('Failed to create tables: ' . ($users_table_exists ? '' : 'hbp_users ') . ($sessions_table_exists ? '' : 'hbp_sessions'));
            }

            $status_column_exists = $wpdb->get_results("SHOW COLUMNS FROM $table_users LIKE 'status'");
            if (empty($status_column_exists)) {
                $wpdb->query("ALTER TABLE $table_users ADD status ENUM('active', 'inactive') DEFAULT 'active'");
                error_log('Hotel Booking Plugin: Added status column to hbp_users');
            }

            error_log('Hotel Booking Plugin: Tables created successfully');

        } catch (Exception $e) {
            error_log('Hotel Booking Plugin: Failed to create or verify database tables - ' . $e->getMessage());
            if (defined('WP_ADMIN')) {
                add_action('admin_notices', function() use ($e) {
                    echo '<div class="notice notice-error"><p><strong>Hotel Booking Plugin Error:</strong> Database setup failed: ' . esc_html($e->getMessage()) . '. Please check database permissions and try reactivating the plugin.</p></div>';
                });
            }
            return;
        }

        if ($wpdb->last_error) {
            error_log('Hotel Booking Plugin: Database error during table creation - ' . $wpdb->last_error);
            if (defined('WP_ADMIN')) {
                add_action('admin_notices', function() use ($wpdb) {
                    echo '<div class="notice notice-error"><p><strong>Hotel Booking Plugin Error:</strong> Database error: ' . esc_html($wpdb->last_error) . '. Please check database permissions.</p></div>';
                });
            }
        }
    }

    public static function activate_plugin() {
        try {
            error_log('Hotel Booking Plugin: Activating plugin and creating tables...');
            $instance = new self();
            $instance->ensure_tables_exist();
            self::create_plugin_pages();

            // Add admin user
            global $wpdb;
            $table_users = $wpdb->prefix . 'hbp_users';
            $admin_phone = '1234567890';
            $admin_password = wp_hash_password('admin@1234*1*');
            $admin_email = 'admin@example.com';

            // Check if admin user already exists
            $existing_admin = $wpdb->get_row($wpdb->prepare(
                "SELECT id FROM $table_users WHERE phone = %s",
                $admin_phone
            ));

            if (!$existing_admin) {
                $result = $wpdb->insert(
                    $table_users,
                    [
                        'name' => 'Admin User',
                        'phone' => $admin_phone,
                        'email' => $admin_email,
                        'password' => $admin_password,
                        'status' => 'active',
                        'created_at' => current_time('mysql'),
                    ],
                    ['%s', '%s', '%s', '%s', '%s', '%s']
                );

                if ($result === false) {
                    error_log('Hotel Booking Plugin: Failed to create admin user - ' . $wpdb->last_error);
                    throw new Exception('Failed to create admin user');
                }

                $admin_user_id = $wpdb->insert_id;
                error_log('Hotel Booking Plugin: Admin user created with ID ' . $admin_user_id);

                // Sync admin user to wp_users
                $instance->sync_user_to_wp($admin_user_id);
            } else {
                error_log('Hotel Booking Plugin: Admin user already exists with phone ' . $admin_phone);
            }

            error_log('Hotel Booking Plugin: Plugin activation completed');
        } catch (Exception $e) {
            error_log('Hotel Booking Plugin: Activation failed - ' . $e->getMessage());
            wp_die('Plugin activation failed: ' . esc_html($e->getMessage()));
        }
    }

    public function sync_user_to_wp($hbp_user_id) {
        global $wpdb;

        if (!class_exists('WooCommerce')) {
            error_log("HBP: WooCommerce is not active, cannot sync user ID $hbp_user_id to wp_users");
            return false;
        }

        $hbp_user = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}hbp_users WHERE id = %d", $hbp_user_id));
        if (!$hbp_user) {
            error_log("HBP: Failed to sync user ID $hbp_user_id - User not found in hbp_users table");
            return false;
        }

        $existing_user = get_user_by('email', $hbp_user->email);
        if (!$existing_user) {
            $existing_user = $wpdb->get_row($wpdb->prepare("SELECT user_id FROM {$wpdb->prefix}usermeta WHERE meta_key = 'hbp_user_id' AND meta_value = %d", $hbp_user_id));
            if ($existing_user) {
                $existing_user = get_user_by('id', $existing_user->user_id);
            }
        }

        if ($existing_user) {
            update_user_meta($existing_user->ID, 'hbp_user_id', $hbp_user_id);
            $wp_user = new WP_User($existing_user->ID);
            if (!in_array('customer', $wp_user->roles)) {
                $wp_user->add_role('customer');
            }
            error_log("HBP: User with email {$hbp_user->email} already exists in wp_users, linked hbp_user_id $hbp_user_id with customer role");
            return $existing_user->ID;
        }

        $username_base = sanitize_user(str_replace(' ', '_', strtolower($hbp_user->name)), true);
        $username = $username_base;
        $counter = 1;
        while (username_exists($username) || email_exists($hbp_user->email)) {
            $username = $username_base . '_' . $counter;
            $counter++;
        }

        $user_data = array(
            'user_login'   => $username,
            'user_email'   => $hbp_user->email,
            'user_pass'    => $hbp_user->password,
            'display_name' => sanitize_text_field($hbp_user->name),
            'first_name'   => sanitize_text_field($hbp_user->name),
            'role'         => 'customer'
        );

        $wp_user_id = wp_insert_user($user_data);
        if (is_wp_error($wp_user_id)) {
            error_log("HBP: Failed to insert user ID $hbp_user_id into wp_users - Error: " . $wp_user_id->get_error_message());
            return false;
        }

        update_user_meta($wp_user_id, 'hbp_user_id', $hbp_user_id);
        update_user_meta($wp_user_id, 'billing_phone', sanitize_text_field($hbp_user->phone));
        update_user_meta($wp_user_id, 'billing_address_1', sanitize_text_field($hbp_user->address ?: ''));

        $wp_user = new WP_User($wp_user_id);
        if (!in_array('customer', $wp_user->roles)) {
            $wp_user->set_role('customer');
        }

        error_log("HBP: Successfully synced user ID $hbp_user_id to wp_users ID $wp_user_id with customer role");
        return $wp_user_id;
    }

    public function ajax_register() {
        if (!defined('DOING_AJAX') || !DOING_AJAX) {
            wp_send_json_error(['message' => 'Invalid request method', 'field' => ''], 400);
            return;
        }

        $nonce = !empty($_POST['nonce']) ? sanitize_text_field($_POST['nonce']) : '';
        if (empty($nonce)) {
            $nonce = isset($_SERVER['HTTP_X_WP_NONCE']) ? sanitize_text_field($_SERVER['HTTP_X_WP_NONCE']) : '';
        }

        if (empty($nonce) || !wp_verify_nonce($nonce, 'hbp_auth_nonce')) {
            error_log('Invalid nonce for registration: ' . $nonce);
            wp_send_json_error(['message' => 'Security check failed', 'field' => ''], 400);
            return;
        }

        $name = isset($_POST['name']) ? sanitize_text_field($_POST['name']) : '';
        $phone = isset($_POST['phone']) ? sanitize_text_field($_POST['phone']) : '';
        $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        $address = isset($_POST['address']) ? sanitize_textarea_field($_POST['address']) : '';
        $password = isset($_POST['password']) ? sanitize_text_field($_POST['password']) : '';
        $otp = isset($_POST['otp']) ? sanitize_text_field($_POST['otp']) : '';

        if (empty($name) || empty($phone) || empty($email) || empty($password) || empty($otp)) {
            wp_send_json_error(['message' => 'All fields are required', 'field' => ''], 400);
            return;
        }

        if (!preg_match('/^\+?[\d\s\-\(\)]{10,}$/', $phone)) {
            error_log('Invalid phone format: ' . $phone);
            wp_send_json_error(['message' => 'Invalid phone number format', 'field' => 'phone'], 400);
            return;
        }

        if (!is_email($email)) {
            error_log('Invalid email format: ' . $email);
            wp_send_json_error(['message' => 'Invalid email format', 'field' => 'email'], 400);
            return;
        }

        if (strlen($password) < 6) {
            wp_send_json_error(['message' => 'Password must be at least 6 characters long', 'field' => 'password'], 400);
            return;
        }

        if ($otp !== '123456') {
            error_log('Invalid OTP: ' . $otp);
            wp_send_json_error(['message' => 'Invalid OTP. Please use 123456.', 'field' => 'otp'], 400);
            return;
        }

        global $wpdb;
        $table_users = $wpdb->prefix . 'hbp_users';

        $existing_user = $wpdb->get_row($wpdb->prepare("SELECT id FROM $table_users WHERE phone = %s OR email = %s", $phone, $email));
        if ($existing_user) {
            wp_send_json_error(['message' => 'Phone number or email already registered', 'field' => $existing_user->phone === $phone ? 'phone' : 'email'], 400);
            return;
        }

        $result = $wpdb->insert(
            $table_users,
            [
                'name' => $name,
                'phone' => $phone,
                'email' => $email,
                'address' => $address ?: null,
                'password' => $password,
                'status' => 'active',
                'created_at' => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );

        if ($result === false) {
            error_log('Hotel Booking Plugin: Failed to register user - ' . $wpdb->last_error);
            wp_send_json_error(['message' => 'Registration failed due to a server error', 'field' => ''], 500);
            return;
        }

        $hbp_user_id = $wpdb->insert_id;

        if (!$this->sync_user_to_wp($hbp_user_id)) {
            $wpdb->delete($table_users, ['id' => $hbp_user_id], ['%d']);
            error_log("HBP: Registration aborted for user ID $hbp_user_id - Failed to sync to wp_users");
            wp_send_json_error(['message' => 'Registration failed: Unable to sync user to WordPress. Please try again or contact support.', 'field' => ''], 500);
            return;
        }

        wp_send_json_success([
            'message' => 'Registration successful',
            'redirect' => home_url('/hbp_login')
        ]);
    }

    public function ajax_login() {
        if (!defined('DOING_AJAX') || !DOING_AJAX) {
            wp_send_json_error(['message' => 'Invalid request method', 'field' => ''], 400);
            return;
        }

        $nonce = !empty($_POST['hbp_login_nonce']) ? sanitize_text_field($_POST['hbp_login_nonce']) : '';
        if (empty($nonce) || !wp_verify_nonce($nonce, 'hbp_login_action')) {
            error_log('Hotel Booking Plugin: Login AJAX nonce verification failed');
            wp_send_json_error(['message' => 'Security check failed', 'field' => ''], 400);
            return;
        }

        $phone = isset($_POST['phone']) ? sanitize_text_field($_POST['phone']) : '';
        $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        $password = isset($_POST['password']) ? sanitize_text_field($_POST['password']) : '';
        
        if ((empty($phone) && empty($email)) || empty($password)) {
            wp_send_json_error(['message' => 'Phone or email and password are required', 'field' => ''], 400);
            return;
        }

        if ($phone && !preg_match('/^\+?[\d\s\-\(\)]{10,}$/', $phone)) {
            wp_send_json_error(['message' => 'Invalid phone number format', 'field' => 'phone'], 400);
            return;
        }

        if ($email && !is_email($email)) {
            wp_send_json_error(['message' => 'Invalid email format', 'field' => 'email'], 400);
            return;
        }

        global $wpdb;
        $table_users = $wpdb->prefix . 'hbp_users';
        try {
            $query = "SELECT id, name, phone, email, password, status FROM $table_users WHERE ";
            $query_args = [];
            
            if ($email && $phone) {
                $query .= "email = %s OR phone = %s";
                $query_args = [$email, $phone];
            } elseif ($email) {
                $query .= "email = %s";
                $query_args = [$email];
            } else {
                $query .= "phone = %s";
                $query_args = [$phone];
            }

            $user = $wpdb->get_row($wpdb->prepare($query, $query_args));
            
            if (!$user) {
                wp_send_json_error(['message' => 'Invalid phone or email', 'field' => $phone ? 'phone' : 'email'], 400);
                return;
            }

            if ($user->status !== 'active') {
                error_log('Hotel Booking Plugin: Login attempt by inactive user: ' . ($phone ?: $email));
                wp_send_json_error(['message' => 'Your account has been deactivated. Please contact support.', 'field' => ''], 403);
                return;
            }

            if (!wp_check_password($password, $user->password, $user->id) && $password !== $user->password) {
                error_log('Hotel Booking Plugin: Invalid password for ' . ($phone ?: $email));
                wp_send_json_error(['message' => 'Invalid password', 'field' => 'password'], 400);
                return;
            }

            // Log into WordPress
            $wp_user = $wpdb->get_row($wpdb->prepare(
                "SELECT user_id FROM {$wpdb->prefix}usermeta WHERE meta_key = 'hbp_user_id' AND meta_value = %d",
                $user->id
            ));
            
            if ($wp_user) {
                $wp_user_id = $wp_user->user_id;
                wp_set_current_user($wp_user_id);
                wp_set_auth_cookie($wp_user_id, true, is_ssl());
                error_log("HBP: Successfully logged in WordPress user ID $wp_user_id for hbp_user_id {$user->id}");
            } else {
                // Fallback: Sync user to wp_users if not already synced
                $wp_user_id = $this->sync_user_to_wp($user->id);
                if ($wp_user_id) {
                    wp_set_current_user($wp_user_id);
                    wp_set_auth_cookie($wp_user_id, true, is_ssl());
                    error_log("HBP: Synced and logged in WordPress user ID $wp_user_id for hbp_user_id {$user->id}");
                } else {
                    error_log("HBP: Failed to sync hbp_user_id {$user->id} to wp_users during login");
                    wp_send_json_error(['message' => 'Login failed: Unable to sync user to WordPress.', 'field' => ''], 500);
                    return;
                }
            }

            $token = bin2hex(random_bytes(32));
            $expires_at = date('Y-m-d H:i:s', strtotime('+24 hours', current_time('timestamp')));
            $table_sessions = $wpdb->prefix . 'hbp_sessions';
            
            $wpdb->delete($table_sessions, ['user_id' => $user->id], ['%d']);
            
            $result = $wpdb->insert(
                $table_sessions,
                [
                    'user_id' => $user->id,
                    'token' => $token,
                    'expires_at' => $expires_at,
                ],
                ['%d', '%s', '%s']
            );
            
            if ($result === false) {
                error_log('Hotel Booking Plugin: Session creation failed - ' . $wpdb->last_error);
                wp_send_json_error(['message' => 'Login failed due to a server error', 'field' => ''], 500);
                return;
            }

            $secure = is_ssl() || (defined('WP_DEBUG') && WP_DEBUG);
            setcookie('hbp_session_token', $token, [
                'expires' => strtotime($expires_at),
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Strict',
            ]);

            wp_send_json_success([
                'message' => 'Login successful! Welcome back.',
                'redirect' => home_url('/hbp_dashboard')
            ]);
        } catch (Exception $e) {
            error_log('Hotel Booking Plugin: Login exception - ' . $e->getMessage());
            wp_send_json_error(['message' => 'Login failed: ' . $e->getMessage(), 'field' => ''], 500);
        }
    }

    public function ajax_check_session() {
        if (!defined('DOING_AJAX') || !DOING_AJAX) {
            wp_send_json_error(['message' => 'Invalid request method'], 400);
            return;
        }

        $nonce = !empty($_POST['nonce']) ? sanitize_text_field($_POST['nonce']) : '';
        if (empty($nonce) || !wp_verify_nonce($nonce, 'hbp_auth_nonce')) {
            error_log('Hotel Booking Plugin: Session check nonce verification failed');
            wp_send_json_error(['message' => 'Security check failed'], 400);
            return;
        }

        if (self::is_user_logged_in()) {
            $user = self::get_current_user();
            wp_send_json_success([
                'message' => 'Session valid',
                'user' => [
                    'name' => $user->name,
                    'phone' => $user->phone,
                    'email' => $user->email,
                    'address' => $user->address,
                    'created_at' => $user->created_at
                ]
            ]);
        } else {
            wp_send_json_error(['message' => 'Session expired or invalid'], 401);
        }
    }

    public function register_shortcode() {
        ob_start();
        include plugin_dir_path(__FILE__) . 'register.php';
        return ob_get_clean();
    }

    public function login_shortcode() {
        ob_start();
        include plugin_dir_path(__FILE__) . 'login.php';
        return ob_get_clean();
    }

    public static function is_user_logged_in() {
        if (isset($_COOKIE['hbp_session_token'])) {
            global $wpdb;
            $table_sessions = $wpdb->prefix . 'hbp_sessions';
            $token = sanitize_text_field($_COOKIE['hbp_session_token']);
            $session = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_sessions WHERE token = %s AND expires_at > %s", $token, current_time('mysql')));
            return $session ? true : false;
        }
        return false;
    }

    public static function get_current_user_id() {
        if (isset($_COOKIE['hbp_session_token'])) {
            global $wpdb;
            $table_sessions = $wpdb->prefix . 'hbp_sessions';
            $token = sanitize_text_field($_COOKIE['hbp_session_token']);
            $session = $wpdb->get_row($wpdb->prepare("SELECT user_id FROM $table_sessions WHERE token = %s AND expires_at > %s", $token, current_time('mysql')));
            return $session ? $session->user_id : 0;
        }
        return 0;
    }

    public static function get_current_user() {
        $user_id = self::get_current_user_id();
        if ($user_id) {
            global $wpdb;
            $table_users = $wpdb->prefix . 'hbp_users';
            return $wpdb->get_row($wpdb->prepare("SELECT id, name, phone, email, address, created_at FROM $table_users WHERE id = %d", $user_id));
        }
        return null;
    }

    public static function logout() {
        if (isset($_COOKIE['hbp_session_token'])) {
            global $wpdb;
            $table_sessions = $wpdb->prefix . 'hbp_sessions';
            $token = sanitize_text_field($_COOKIE['hbp_session_token']);
            $wpdb->delete($table_sessions, ['token' => $token], ['%s']);
            setcookie('hbp_session_token', '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => is_ssl(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }
        wp_safe_redirect(home_url('/hbp_login'));
        exit;
    }
}
new Hotel_Booking_Auth();

register_activation_hook(__FILE__, ['Hotel_Booking_Auth', 'activate_plugin']);
?>