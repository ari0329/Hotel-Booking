<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define default theme color if not set in options
$theme_color = get_option('hbp_theme_color', '#1a3c6d'); // Default to a blue shade, e.g., #1a3c6d

// Function to check session and get user data
function get_dashboard_user_data() {
    if (!isset($_COOKIE['hbp_session_token'])) {
        error_log('Hotel Booking Plugin: No session token found in cookies');
        return false;
    }

    global $wpdb;
    $table_sessions = $wpdb->prefix . 'hbp_sessions';
    $table_users = $wpdb->prefix . 'hbp_users';
    
    $token = sanitize_text_field($_COOKIE['hbp_session_token']);
    
    // Check if session exists and is valid
    $session = $wpdb->get_row($wpdb->prepare("
        SELECT s.user_id, s.expires_at, u.id, u.name, u.phone, u.email, u.address, u.created_at, u.status, u.password
        FROM $table_sessions s
        JOIN $table_users u ON s.user_id = u.id
        WHERE s.token = %s AND s.expires_at > %s AND u.status = 'active'
    ", $token, current_time('mysql')));
    
    if (!$session) {
        error_log('Hotel Booking Plugin: Invalid or expired session token');
        return false;
    }
    
    error_log('Hotel Booking Plugin: Valid session found for user ID: ' . $session->user_id);
    return $session;
}

// Function to sync hotel to WooCommerce product
function sync_hotel_to_wc_product($hotel_id) {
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
    $description = wp_kses_post($hotel->description ?? 'No description available') . "\n\n";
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

// Check if user is logged in and get user data
$current_user = get_dashboard_user_data();

if (!$current_user) {
    // User is not logged in or session is invalid
    error_log('Hotel Booking Plugin: User not logged in, redirecting to login page');
    ?>
    <div class="hbp-dashboard-wrap">
        <div class="hbp-dashboard-container">
            <div class="hbp-message hbp-error">
                <p>You need to be logged in to access this page. <a href="<?php echo esc_url(home_url('/hbp_login')); ?>">Please login here</a>.</p>
            </div>
        </div>
    </div>
    <script>
        setTimeout(function() {
            window.location.href = '<?php echo esc_url(home_url('/hbp_login')); ?>';
        }, 3000);
    </script>
    <?php
    return;
}

// Get messages from URL parameters
$error = isset($_GET['error']) ? sanitize_text_field($_GET['error']) : '';
$success = isset($_GET['success']) ? sanitize_text_field($_GET['success']) : '';

// Handle logout
if (isset($_GET['logout']) && $_GET['logout'] === '1') {
    if (isset($_GET['_wpnonce']) && wp_verify_nonce($_GET['_wpnonce'], 'hbp_logout')) {
        // Clear session from database
        global $wpdb;
        $table_sessions = $wpdb->prefix . 'hbp_sessions';
        $token = sanitize_text_field($_COOKIE['hbp_session_token']);
        $wpdb->delete($table_sessions, ['token' => $token], ['%s']);
        
        // Clear cookie
        setcookie('hbp_session_token', '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        
        wp_safe_redirect(home_url('/hbp_login')); 
        exit;
    }
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hbp_edit_profile_nonce']) && wp_verify_nonce($_POST['hbp_edit_profile_nonce'], 'hbp_edit_profile')) {
    global $wpdb;
    $table_users = $wpdb->prefix . 'hbp_users';
    
    $name = sanitize_text_field($_POST['hbp_name']);
    $address = sanitize_textarea_field($_POST['hbp_address']);
    
    $updated = $wpdb->update(
        $table_users,
        [
            'name' => $name,
            'address' => $address,
        ],
        ['id' => $current_user->user_id],
        ['%s', '%s'],
        ['%d']
    );
    
    if ($updated !== false) {
        // Refresh user data
        $current_user = get_dashboard_user_data();
        $success = 'Profile updated successfully!';
    } else {
        $error = 'Failed to update profile. Please try again.';
    }
}

// Handle hotel addition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hbp_add_hotel_nonce']) && wp_verify_nonce($_POST['hbp_add_hotel_nonce'], 'hbp_add_hotel')) {
    global $wpdb;
    $table_hotels = $wpdb->prefix . 'hbp_hotels';
    $table_floors = $wpdb->prefix . 'hbp_floors';
    $table_rooms = $wpdb->prefix . 'hbp_rooms';
    
    $hotel_name = sanitize_text_field($_POST['hotel_name'] ?? '');
    $floor_count = max(1, intval($_POST['floor_count'] ?? 1));
    $description = wp_kses_post($_POST['hotel_description'] ?? '');
    $thumbnail = '';
    $gallery = '';

    // Verify table and column existence
    $thumbnail_column_exists = $wpdb->get_results("SHOW COLUMNS FROM $table_hotels LIKE 'thumbnail'");
    $gallery_column_exists = $wpdb->get_results("SHOW COLUMNS FROM $table_hotels LIKE 'gallery'");
    $price_columns_exist = $wpdb->get_results("SHOW COLUMNS FROM $table_rooms LIKE 'yearly_price'")
        && $wpdb->get_results("SHOW COLUMNS FROM $table_rooms LIKE 'monthly_price'")
        && $wpdb->get_results("SHOW COLUMNS FROM $table_rooms LIKE 'daily_price'");
    
    // Handle thumbnail upload
    if ($thumbnail_column_exists && !empty($_FILES['hotel_thumbnail']['name']) && $_FILES['hotel_thumbnail']['error'] === UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        $max_size = 5 * 1024 * 1024; // 5MB
        $file = $_FILES['hotel_thumbnail'];
        if (!in_array($file['type'], $allowed_types)) {
            $error = 'Invalid thumbnail file type. Allowed types: JPEG, PNG, GIF.';
            error_log('Hotel Booking Plugin: Invalid thumbnail file type for hotel - ' . $file['type']);
        } elseif ($file['size'] > $max_size) {
            $error = 'Thumbnail file too large. Max size: 5MB.';
            error_log('Hotel Booking Plugin: Thumbnail file too large - ' . $file['size']);
        } else {
            try {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                $upload = wp_handle_upload($file, ['test_form' => false]);
                if (isset($upload['error'])) {
                    $error = 'Thumbnail upload failed: ' . $upload['error'];
                    error_log('Hotel Booking Plugin: Thumbnail upload error - ' . $upload['error']);
                } else {
                    $thumbnail = $upload['url'];
                    error_log('Hotel Booking Plugin: Thumbnail uploaded successfully - ' . $thumbnail);
                }
            } catch (Exception $e) {
                $error = 'Thumbnail upload failed: ' . $e->getMessage();
                error_log('Hotel Booking Plugin: Thumbnail upload exception - ' . $e->getMessage());
            }
        }
    } elseif ($thumbnail_column_exists && $_FILES['hotel_thumbnail']['error'] !== UPLOAD_ERR_NO_FILE) {
        $error = 'Thumbnail upload error: ' . $_FILES['hotel_thumbnail']['error'];
        error_log('Hotel Booking Plugin: Thumbnail upload error code - ' . $_FILES['hotel_thumbnail']['error']);
    }

    // Handle gallery from media library
    if ($gallery_column_exists && !empty($_POST['hotel_gallery_ids'])) {
        $gallery_ids = array_map('intval', explode(',', $_POST['hotel_gallery_ids']));
        $gallery_urls = [];
        foreach ($gallery_ids as $id) {
            $url = wp_get_attachment_url($id);
            if ($url) {
                $gallery_urls[] = $url;
            } else {
                error_log('Hotel Booking Plugin: Invalid gallery image ID ' . $id);
            }
        }
        if (!empty($gallery_urls)) {
            $gallery = implode(',', $gallery_urls);
            error_log('Hotel Booking Plugin: Gallery images processed - ' . $gallery);
        } else {
            $error = 'No valid gallery images selected.';
            error_log('Hotel Booking Plugin: No valid gallery images found for hotel');
        }
    }

    // Validate inputs
    if (empty($hotel_name)) {
        $error = 'Hotel name is required.';
        error_log('Hotel Booking Plugin: Hotel name missing');
    } elseif ($floor_count < 1) {
        $error = 'At least one floor is required.';
        error_log('Hotel Booking Plugin: Invalid floor count - ' . $floor_count);
    } elseif (!$price_columns_exist) {
        $error = 'Cannot save prices: price columns are missing in the database.';
        error_log('Hotel Booking Plugin: Price columns missing in hbp_rooms table');
    } elseif (!$thumbnail_column_exists && !empty($thumbnail)) {
        $error = 'Cannot save thumbnail: thumbnail column is missing in the database.';
        error_log('Hotel Booking Plugin: Thumbnail column missing in hbp_hotels table');
    } elseif (!$gallery_column_exists && !empty($gallery)) {
        $error = 'Cannot save gallery: gallery column is missing in the database.';
        error_log('Hotel Booking Plugin: Gallery column missing in hbp_hotels table');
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
                if ($daily_price <= 0) {
                    $error = "Daily price for Room $j on Floor $i must be greater than 0.";
                    error_log("Hotel Booking Plugin: Invalid daily price for Room $j on Floor $i");
                    break 2;
                }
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

        if (!$error) {
            // Insert new hotel
            $hotel_data = [
                'name' => $hotel_name,
                'description' => $description,
                'status' => 'active'
            ];
            $hotel_format = ['%s', '%s', '%s'];
            if ($thumbnail_column_exists && !empty($thumbnail)) {
                $hotel_data['thumbnail'] = $thumbnail;
                $hotel_format[] = '%s';
            }
            if ($gallery_column_exists && !empty($gallery)) {
                $hotel_data['gallery'] = $gallery;
                $hotel_format[] = '%s';
            }

            try {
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
                    error_log('Hotel Booking Plugin: Hotel inserted successfully, ID: ' . $hotel_id);
                    foreach ($floor_data as $i => $data) {
                        // Insert floor
                        $floor_result = $wpdb->insert($table_floors, [
                            'hotel_id' => $hotel_id,
                            'floor_number' => $i + 1,
                            'total_rooms' => $data['rooms'],
                            'available_rooms' => $data['rooms']
                        ], ['%d', '%d', '%d', '%d']);
                        if ($floor_result === false) {
                            $error = 'Failed to insert floor data: ' . $wpdb->last_error;
                            error_log('Hotel Booking Plugin: Failed to insert floor data for hotel ID ' . $hotel_id . ' - ' . $wpdb->last_error);
                            // Rollback hotel insertion
                            $wpdb->delete($table_hotels, ['id' => $hotel_id], ['%d']);
                            break;
                        }
                        $floor_id = $wpdb->insert_id;
                        // Insert rooms
                        foreach ($data['room_data'] as $room) {
                            $room_result = $wpdb->insert($table_rooms, [
                                'hotel_id' => $hotel_id,
                                'floor_id' => $floor_id,
                                'room_number' => $room['room_number'],
                                'yearly_price' => $room['yearly_price'],
                                'monthly_price' => $room['monthly_price'],
                                'daily_price' => $room['daily_price'],
                                'is_available' => 1
                            ], ['%d', '%d', '%d', '%f', '%f', '%f', '%d']);
                            if ($room_result === false) {
                                $error = 'Failed to insert room data: ' . $wpdb->last_error;
                                error_log('Hotel Booking Plugin: Failed to insert room data for floor ID ' . $floor_id . ' - ' . $wpdb->last_error);
                                // Rollback floor and hotel insertion
                                $wpdb->delete($table_floors, ['id' => $floor_id], ['%d']);
                                $wpdb->delete($table_hotels, ['id' => $hotel_id], ['%d']);
                                break 2;
                            }
                        }
                    }
                    if (!$error) {
                        // Sync hotel to WooCommerce
                        if (class_exists('WooCommerce') && class_exists('WC_Product_Simple')) {
                            $product_id = sync_hotel_to_wc_product($hotel_id);
                            if (!$product_id) {
                                $error = 'Failed to sync hotel to WooCommerce product.';
                                error_log('Hotel Booking Plugin: Failed to sync hotel ID ' . $hotel_id . ' to WooCommerce product');
                            } else {
                                $success = 'Hotel added and synced to WooCommerce successfully!';
                            }
                        } else {
                            $success = 'Hotel added successfully without WooCommerce sync (WooCommerce not active).';
                            error_log('Hotel Booking Plugin: WooCommerce not active for hotel ID ' . $hotel_id);
                        }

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
                }
            } catch (Exception $e) {
                $error = 'Failed to process hotel data: ' . $e->getMessage();
                error_log('Hotel Booking Plugin: Exception in hotel addition - ' . $e->getMessage());
            }
        }
    }
}

// Handle hotel toggle
if (isset($_GET['toggle']) && isset($_GET['_wpnonce']) && wp_verify_nonce($_GET['_wpnonce'], 'hbp_toggle_hotel')) {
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
    } else {
        $success = 'Hotel status updated successfully!';
    }
}

// Check if the user is an admin
$is_admin = ($current_user->phone === '1234567890' && wp_check_password('admin@1234*1*', $current_user->password, $current_user->user_id));
?>

<div class="hbp-dashboard-wrap">
    <div class="hbp-dashboard-container">
        <!-- Header -->
        <div class="hbp-dashboard-header">
            <h1>Welcome back, <?php echo esc_html($current_user->name); ?>!</h1>
            <div class="hbp-user-actions">
                <span class="hbp-session-info">Session expires: <?php echo date('M j, Y g:i A', strtotime($current_user->expires_at)); ?></span>
                <a href="<?php echo esc_url(wp_nonce_url(add_query_arg('logout', '1'), 'hbp_logout')); ?>" class="hbp-logout-btn">Logout</a>
            </div>
        </div>

        <!-- Notifications -->
        <?php if ($error): ?>
            <div class="hbp-notification hbp-error">
                <span class="hbp-notification-icon">⚠️</span>
                <div class="hbp-notification-content">
                    <strong>Error:</strong> <?php echo esc_html($error); ?>
                </div>
                <button class="hbp-notification-close">×</button>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="hbp-notification hbp-success">
                <span class="hbp-notification-icon">✅</span>
                <div class="hbp-notification-content">
                    <strong>Success:</strong> <?php echo esc_html($success); ?>
                </div>
                <button class="hbp-notification-close">×</button>
            </div>
        <?php endif; ?>

        <!-- Dashboard Content -->
        <div class="hbp-dashboard-content">
            <?php if ($is_admin): ?>
                <!-- Admin Dashboard View with Side Tabs -->
                <div class="hbp-admin-dashboard">
                    <div class="hbp-tabs">
                        <button class="hbp-tab-link active" data-tab="user-list">User List</button>
                        <button class="hbp-tab-link" data-tab="hotel-list">Hotel List</button>
                        <button class="hbp-tab-link" data-tab="booking-list">Booking List</button>
                        <button class="hbp-tab-link" data-tab="add-hotel">Add Hotel</button>
                    </div>
                    <div class="hbp-tab-content">
                        <!-- User List Tab -->
                        <div id="user-list" class="hbp-tab-pane active">
                            <h3>User List</h3>
                            <?php
                            global $wpdb;
                            $table_users = $wpdb->prefix . 'hbp_users';
                            $users = $wpdb->get_results("SELECT id, name, phone, email, address, status, created_at FROM $table_users WHERE phone != '1234567890'");
                            ?>
                            <?php if ($users): ?>
                                <table class="hbp-user-table">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Name</th>
                                            <th>Phone</th>
                                            <th>Email</th>
                                            <th>Address</th>
                                            <th>Status</th>
                                            <th>Created At</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($users as $user): ?>
                                            <tr>
                                                <td><?php echo esc_html($user->id); ?></td>
                                                <td><?php echo esc_html($user->name); ?></td>
                                                <td><?php echo esc_html($user->phone); ?></td>
                                                <td><?php echo esc_html($user->email ?: 'N/A'); ?></td>
                                                <td><?php echo esc_html($user->address ?: 'N/A'); ?></td>
                                                <td><span class="hbp-status hbp-status-<?php echo esc_attr($user->status); ?>"><?php echo esc_html(ucfirst($user->status)); ?></span></td>
                                                <td><?php echo date('F j, Y', strtotime($user->created_at)); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <p>No users found.</p>
                            <?php endif; ?>
                        </div>
                        <!-- Hotel List Tab -->
                        <div id="hotel-list" class="hbp-tab-pane">
                            <h3>Hotel List</h3>
                            <?php
                            global $wpdb;
                            $table_hotels = $wpdb->prefix . 'hbp_hotels';
                            $table_floors = $wpdb->prefix . 'hbp_floors';
                            $table_rooms = $wpdb->prefix . 'hbp_rooms';
                            $hotels = $wpdb->get_results("
                                SELECT h.id, h.name, h.thumbnail, h.description, h.gallery, COALESCE(COUNT(f.id), 0) as total_floors, 
                                       COALESCE(SUM(f.total_rooms), 0) as total_rooms, COALESCE(SUM(f.available_rooms), 0) as available_rooms, 
                                       MIN(r.daily_price) as min_price, h.status
                                FROM $table_hotels h
                                LEFT JOIN $table_floors f ON h.id = f.hotel_id
                                LEFT JOIN $table_rooms r ON f.id = r.floor_id
                                GROUP BY h.id
                            ");
                            ?>
                            <?php if ($hotels): ?>
                                <table class="hbp-user-table">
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
                                                    <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['toggle' => $hotel->id]), 'hbp_toggle_hotel')); ?>" class="hbp-btn hbp-btn-secondary">
                                                        <?php echo ($hotel->status == 'active') ? 'Deactivate' : 'Activate'; ?>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <p>No hotels found.</p>
                            <?php endif; ?>
                        </div>
                        <!-- Booking List Tab -->
                        <div id="booking-list" class="hbp-tab-pane">
                            <h3>Booking List</h3>
                            <?php
                            global $wpdb;
                            $table_booking = $wpdb->prefix . 'hbp_booking';
                            $table_hotels = $wpdb->prefix . 'hbp_hotels';
                            $table_rooms = $wpdb->prefix . 'hbp_rooms';
                            $table_users = $wpdb->prefix . 'hbp_users';
                            $bookings = $wpdb->get_results("
                                SELECT b.*, h.name as hotel_name, r.room_number, u.name as user_name, u.email as user_email, u.phone as user_phone
                                FROM $table_booking b
                                JOIN $table_hotels h ON b.hotel_id = h.id
                                JOIN $table_rooms r ON b.room_id = r.id
                                LEFT JOIN $table_users u ON b.user_id = u.id
                                ORDER BY b.created_at DESC
                            ");
                            ?>
                            <?php if ($bookings): ?>
                                <table class="hbp-user-table">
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
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <p>No bookings found.</p>
                            <?php endif; ?>
                        </div>
                        <!-- Add Hotel Tab -->
                        <div id="add-hotel" class="hbp-tab-pane">
                            <h3>Add New Hotel</h3>
                            <form method="POST" action="" enctype="multipart/form-data">
                                <?php wp_nonce_field('hbp_add_hotel', 'hbp_add_hotel_nonce'); ?>
                                <input type="hidden" name="hbp_submit_hotel" value="1">
                                <div class="hbp-form-group">
                                    <label for="hotel_name">Hotel Name <span class="required">*</span></label>
                                    <input type="text" id="hotel_name" name="hotel_name" required>
                                </div>
                                <div class="hbp-form-group">
                                    <label for="hotel_description">Description</label>
                                    <?php wp_editor('', 'hotel_description', ['textarea_name' => 'hotel_description', 'editor_height' => 200]); ?>
                                </div>
                                <div class="hbp-form-group">
                                    <label for="hotel_thumbnail">Thumbnail Image</label>
                                    <input type="file" id="hotel_thumbnail" name="hotel_thumbnail" accept="image/jpeg,image/png,image/gif">
                                    <p class="description">Accepted formats: JPEG, PNG, GIF. Max size: 5MB.</p>
                                </div>
                                <div class="hbp-form-group">
                                    <label for="hotel_gallery_ids">Gallery Images</label>
                                    <input type="hidden" name="hotel_gallery_ids" id="hotel_gallery_ids">
                                    <button type="button" class="hbp-btn hbp-btn-secondary" id="hbp_upload_gallery">Select Gallery Images</button>
                                    <div id="hbp_gallery_preview"></div>
                                    <p class="description">Select multiple images from the media library.</p>
                                </div>
                                <div class="hbp-form-group">
                                    <label for="floor_count">Number of Floors <span class="required">*</span></label>
                                    <input type="number" id="floor_count" name="floor_count" value="1" min="1" class="small-text">
                                </div>
                                <div id="hbp_floor_container">
                                    <div class="hbp_floor_section">
                                        <h3>Floor 1</h3>
                                        <div class="hbp-form-group">
                                            <label>Number of Rooms <span class="required">*</span></label>
                                            <input type="number" name="rooms_1" value="1" min="1" class="small-text">
                                        </div>
                                        <div class="hbp_room_section">
                                            <h4>Room 1</h4>
                                            <div class="hbp-form-group">
                                                <label>Yearly Price (₹)</label>
                                                <input type="number" step="0.01" name="yearly_price_1_1" value="0" min="0" class="small-text">
                                            </div>
                                            <div class="hbp-form-group">
                                                <label>Monthly Price (₹)</label>
                                                <input type="number" step="0.01" name="monthly_price_1_1" value="0" min="0" class="small-text">
                                            </div>
                                            <div class="hbp-form-group">
                                                <label>Daily Price (₹) <span class="required">*</span></label>
                                                <input type="number" step="0.01" name="daily_price_1_1" value="0" min="0" class="small-text" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="hbp-form-actions">
                                    <button type="submit" class="hbp-btn hbp-btn-primary">Add Hotel</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <!-- Regular User Dashboard View -->
                <!-- User Info Card -->
                <div class="hbp-card hbp-user-info">
                    <h3>Your Profile</h3>
                    <div class="hbp-user-details">
                        <p><strong>User ID:</strong> <?php echo esc_html($current_user->user_id); ?></p>
                        <p><strong>Name:</strong> <?php echo esc_html($current_user->name); ?></p>
                        <p><strong>Phone:</strong> <?php echo esc_html($current_user->phone); ?></p>
                        <?php if ($current_user->email): ?>
                            <p><strong>Email:</strong> <?php echo esc_html($current_user->email); ?></p>
                        <?php endif; ?>
                        <?php if ($current_user->address): ?>
                            <p><strong>Address:</strong> <?php echo esc_html($current_user->address); ?></p>
                        <?php endif; ?>
                        <p><strong>Account Status:</strong> <span class="hbp-status hbp-status-<?php echo esc_attr($current_user->status); ?>"><?php echo esc_html(ucfirst($current_user->status)); ?></span></p>
                        <p><strong>Member since:</strong> <?php echo date('F j, Y', strtotime($current_user->created_at)); ?></p>
                    </div>
                    <div class="hbp-card-actions">
                        <button class="hbp-btn hbp-btn-secondary hbp-edit-profile-btn">Edit Profile</button>
                    </div>
                </div>

                <!-- Session Info Card -->
                <div class="hbp-card hbp-session-info-card">
                    <h3>Session Information</h3>
                    <div class="hbp-session-details">
                        <p><strong>Session Active:</strong> <span class="hbp-status hbp-status-active">Yes</span></p>
                        <p><strong>Expires At:</strong> <?php echo date('F j, Y g:i A', strtotime($current_user->expires_at)); ?></p>
                        <p><strong>Time Remaining:</strong> <span id="session-countdown"></span></p>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="hbp-card hbp-quick-actions">
                    <h3>Quick Actions</h3>
                    <div class="hbp-action-grid">
                        <a href="<?php echo esc_url(home_url('/hbp_hotel_list')); ?>" class="hbp-action-item">
                            <div class="hbp-action-icon">🏨</div>
                            <div class="hbp-action-text">
                                <strong>New Booking</strong>
                                <span>Book a room now</span>
                            </div>
                        </a>
                        <a href="<?php echo esc_url(home_url('/checkout')); ?>" class="hbp-action-item">
                            <div class="hbp-action-icon">📋</div>
                            <div class="hbp-action-text">
                                <strong>My Bookings</strong>
                                <span>View your reservations</span>
                            </div>
                        </a>
                        <button class="hbp-action-item hbp-edit-profile-btn">
                            <div class="hbp-action-icon">👤</div>
                            <div class="hbp-action-text">
                                <strong>Profile</strong>
                                <span>Update your details</span>
                            </div>
                        </button>
                        <?php
                        $support_phone = get_option('hbp_support_phone', 'N/A');
                        ?>
                        <a href="tel:<?php echo esc_attr($support_phone); ?>" class="hbp-action-item">
                            <div class="hbp-action-icon">🎧</div>
                            <div class="hbp-action-text">
                                <strong>Support</strong>
                                <span>Call <?php echo esc_html($support_phone); ?></span>
                            </div>
                        </a>
                    </div>
                </div>

                <!-- Recent Activity -->
                <div class="hbp-card hbp-recent-activity">
                    <h3>Recent Activity</h3>
                    <div class="hbp-activity-list">
                        <div class="hbp-activity-item">
                            <div class="hbp-activity-icon">🔑</div>
                            <div class="hbp-activity-content">
                                <strong>Account Login</strong>
                                <span>Current session started</span>
                            </div>
                        </div>
                        <div class="hbp-activity-item">
                            <div class="hbp-action-icon">👤</div>
                            <div class="hbp-activity-content">
                                <strong>Account Created</strong>
                                <span><?php echo date('F j, Y', strtotime($current_user->created_at)); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Profile Edit Popup (for non-admin users) -->
        <?php if (!$is_admin): ?>
            <div class="hbp-popup" id="hbp-edit-profile-popup" style="display: none;">
                <div class="hbp-popup-content">
                    <button class="hbp-popup-close">×</button>
                    <h2>Edit Profile</h2>
                    <form method="POST" action="">
                        <?php wp_nonce_field('hbp_edit_profile', 'hbp_edit_profile_nonce'); ?>
                        <div class="hbp-form-group">
                            <label for="hbp_name">Name</label>
                            <input type="text" id="hbp_name" name="hbp_name" value="<?php echo esc_attr($current_user->name); ?>" required>
                        </div>
                        <div class="hbp-form-group">
                            <label for="hbp_address">Address</label>
                            <textarea id="hbp_address" name="hbp_address"><?php echo esc_textarea($current_user->address); ?></textarea>
                        </div>
                        <div class="hbp-form-actions">
                            <button type="submit" class="hbp-btn hbp-btn-primary">Save Changes</button>
                            <button type="button" class="hbp-btn hbp-btn-secondary hbp-popup-close">Cancel</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
        .hbp-dashboard-wrap {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        .hbp-dashboard-container {
            background: #f8f9fa;
            min-height: 100vh;
            padding: 20px;
            overflow-x: auto !important;
        }

        .hbp-dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding: 20px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .hbp-dashboard-header h1 {
            margin: 0;
            color: #333;
            font-size: 28px;
        }

        .hbp-user-actions {
            display: flex;
            align-items: center;
            gap: 15px;
        } 

        .hbp-session-info {
            font-size: 12px;
            color: #666;
            background: #f8f9fa;
            padding: 5px 10px;
            border-radius: 4px;
        }

        .hbp-logout-btn {
            background: #dc3545;
            color: white;
            padding: 10px 20px;
            border-radius: 5px;
            text-decoration: none;
            font-weight: 500;
            transition: background 0.3s;
        }

        .hbp-logout-btn:hover {
            background: #c82333;
            text-decoration: none;
        }

        .hbp-status {
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
            text-transform: uppercase;
        }

        .hbp-status-active {
            background: #d4edda;
            color: #155724;
        }

        .hbp-status-inactive {
            background: #f8d7da;
            color: #721c24;
        }

        .hbp-notification {
            display: flex;
            align-items: center;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            position: relative;
            animation: slideIn 0.3s ease-out;
        }

        .hbp-notification.hbp-success {
            color: #155724;
            background-color: #d4edda;
            border-left: 4px solid #28a745;
        }

        .hbp-notification.hbp-error {
            color: #721c24;
            background-color: #f8d7da;
            border-left: 4px solid #dc3545;
        }

        .hbp-notification-icon {
            font-size: 20px;
            margin-right: 10px;
        }

        .hbp-notification-content {
            flex: 1;
        }

        .hbp-notification-close {
            background: none;
            border: none;
            font-size: 20px;
            cursor: pointer;
            color: inherit;
            opacity: 0.7;
            padding: 0;
            margin-left: 15px;
        }

        .hbp-notification-close:hover {
            opacity: 1;
        }

        @keyframes slideIn {
            from {
                transform: translateY(-10px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .hbp-dashboard-content {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .hbp-card {
            background: white;
            border-radius: 8px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow-x: auto !important;
        }

        .hbp-card h3 {
            margin-top: 0;
            margin-bottom: 20px;
            color: #333;
            font-size: 20px;
        }

        .hbp-user-info {
            grid-column: 1 / -1;
        }

        .hbp-user-details p, .hbp-session-details p {
            margin: 10px 0;
            color: #666;
        }

        .hbp-user-details strong, .hbp-session-details strong {
            color: #333;
            min-width: 80px;
            display: inline-block;
        }

        .hbp-card-actions {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }

        .hbp-btn {
            display: inline-block;
            padding: 10px 20px;
            border-radius: 5px;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
            cursor: pointer;
        }

        .hbp-btn-primary {
            background: <?php echo esc_attr($theme_color); ?>;
            color: white;
        }

        .hbp-btn-primary:hover {
            background: <?php echo esc_attr($theme_color); ?>;
            filter: brightness(0.9);
        }

        .hbp-btn-secondary {
            background: #6c757d;
            color: white;
        }

        .hbp-btn-secondary:hover {
            background: #5a6268;
            text-decoration: none;
        }

        .hbp-action-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .hbp-action-item {
            display: flex;
            align-items: center;
            padding: 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            text-decoration: none;
            color: #333;
            transition: all 0.3s;
            cursor: pointer;
        }

        .hbp-action-item:hover {
            border-color: <?php echo esc_attr($theme_color); ?>;
            background: #f8f9fa;
            text-decoration: none;
            transform: translateY(-2px);
        }

        .hbp-action-icon {
            font-size: 30px;
            margin-right: 15px;
        }

        .hbp-action-text strong {
            display: block;
            margin-bottom: 5px;
        }

        .hbp-action-text span {
            color: #666;
            font-size: 14px;
        }

        .hbp-activity-list {
            space-y: 15px;
        }

        .hbp-activity-item {
            display: flex;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid #eee;
        }

        .hbp-activity-item:last-child {
            border-bottom: none;
        }

        .hbp-activity-icon {
            font-size: 20px;
            margin-right: 15px;
        }

        .hbp-activity-content strong {
            display: block;
            margin-bottom: 5px;
        }

        .hbp-activity-content span {
            color: #666;
            font-size: 14px;
        }

        .hbp-popup {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }

        .hbp-popup-content {
            background: white;
            padding: 20px;
            border-radius: 8px;
            width: 90%;
            max-width: 500px;
            position: relative;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }

        .hbp-popup-close {
            position: absolute;
            top: 10px;
            right: 15px;
            background: none;
            border: none;
            font-size: 20px;
            cursor: pointer;
            color: #333;
        }

        .hbp-popup-close:hover {
            color: #dc3545;
        }

        .hbp-form-group {
            margin-bottom: 20px;
        }

        .hbp-form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #333;
        }

        .hbp-form-group .required {
            color: #dc3545;
        }

        .hbp-form-group input,
        .hbp-form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 14px;
        }

        .hbp-form-group textarea {
            min-height: 100px;
            resize: vertical;
        }

        .hbp-form-group .description {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }

        .hbp-form-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
        }

        .hbp-user-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            overflow-x: auto !important;
            white-space: nowrap;
        }

        .hbp-user-table th,
        .hbp-user-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .hbp-user-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #333;
        }

        .hbp-user-table td {
            color: #666;
        }

        .hbp-admin-dashboard {
            display: flex;
            gap: 20px;
        }

        .hbp-tabs {
            width: 200px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .hbp-tab-link {
            padding: 10px 15px;
            background: #e9ecef;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            color: #333;
            text-align: left;
            transition: all 0.3s;
        }

        .hbp-tab-link:hover {
            background: #d3d6da;
        }

        .hbp-tab-link.active {
            background: <?php echo esc_attr($theme_color); ?>;
            color: white;
        }

        .hbp-tab-content {
            width: 900px;
            min-height: 600px;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow-x: auto !important;
        }

        .hbp-tab-pane {
            display: none;
        }

        .hbp-tab-pane.active {
            display: block;
        }

        .hbp_floor_section {
            margin-bottom: 20px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 5px;
        }

        .hbp_room_section {
            margin-left: 20px;
            margin-top: 10px;
        }

        .hbp_room_section h4 {
            margin: 10px 0;
        }

        #hbp_gallery_preview img {
            max-width: 100px;
            margin: 5px;
        }

        @media (max-width: 1200px) {
            .hbp-tab-content {
                width: 100%;
                max-width: 900px;
            }
        }

        @media (max-width: 768px) {
            .hbp-dashboard-content {
                grid-template-columns: 1fr;
            }
            
            .hbp-dashboard-header {
                flex-direction: column;
                text-align: center;
                gap: 15px;
            }
            
            .hbp-user-actions {
                flex-direction: column;
                gap: 10px;
            }
            
            .hbp-action-grid {
                grid-template-columns: 1fr;
            }
            
            .hbp-notification {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .hbp-notification-close {
                position: absolute;
                top: 10px;
                right: 10px;
                margin: 0;
            }
            
            .hbp-user-table {
                display: block;
                overflow-x: auto;
            }
            
            .hbp-admin-dashboard {
                flex-direction: column;
            }
            
            .hbp-tabs {
                width: 100%;
                flex-direction: row;
                flex-wrap: wrap;
                gap: 5px;
            }
            
            .hbp-tab-link {
                flex: 1;
                text-align: center;
            }

            .hbp-tab-content {
                width: 100%;
                min-height: 400px;
            }
        }

        @media (max-width: 480px) {
            .hbp-tab-content {
                width: 100%;
                min-height: 300px;
                padding: 15px;
            }
        }

        .hbp-message {
            margin-bottom: 20px;
            padding: 15px;
            border-radius: 6px;
            border-left: 4px solid;
        }

        .hbp-message.hbp-error {
            color: #721c24;
            background-color: #f8d7da;
            border-left-color: #dc3545;
        }

        .hbp-message.hbp-success {
            color: #155724;
            background-color: #d4edda;
            border-left-color: #28a745;
        }

        .hbp-message p {
            margin: 0;
            font-weight: 500;
        }

        #session-countdown {
            font-weight: bold;
            color: <?php echo esc_attr($theme_color); ?>;
        }
</style>

<script>
// Session countdown timer (for non-admin users)
<?php if (!$is_admin): ?>
function updateSessionCountdown() {
    const expiresAt = new Date('<?php echo date('c', strtotime($current_user->expires_at)); ?>');
    const now = new Date();
    const timeLeft = expiresAt - now;
    
    if (timeLeft > 0) {
        const hours = Math.floor(timeLeft / (1000 * 60 * 60));
        const minutes = Math.floor((timeLeft % (1000 * 60 * 60)) / (1000 * 60));
        const seconds = Math.floor((timeLeft % (1000 * 60)) / 1000);
        
        document.getElementById('session-countdown').textContent = 
            `${hours}h ${minutes}m ${seconds}s`;
    } else {
        document.getElementById('session-countdown').textContent = 'Session expired';
        document.getElementById('session-countdown').style.color = '#dc3545';
    }
}

// Update countdown every second
setInterval(updateSessionCountdown, 1000);
updateSessionCountdown();

// Popup handling
document.querySelectorAll('.hbp-edit-profile-btn').forEach(button => {
    button.addEventListener('click', () => {
        document.getElementById('hbp-edit-profile-popup').style.display = 'flex';
    });
});

document.querySelectorAll('.hbp-popup-close').forEach(button => {
    button.addEventListener('click', () => {
        document.getElementById('hbp-edit-profile-popup').style.display = 'none';
    });
});

// Close popup when clicking outside
document.getElementById('hbp-edit-profile-popup').addEventListener('click', (e) => {
    if (e.target === e.currentTarget) {
        e.currentTarget.style.display = 'none';
    }
});
<?php else: ?>
// Tab switching for admin dashboard
document.querySelectorAll('.hbp-tab-link').forEach(button => {
    button.addEventListener('click', () => {
        // Remove active class from all tabs and panes
        document.querySelectorAll('.hbp-tab-link').forEach(btn => btn.classList.remove('active'));
        document.querySelectorAll('.hbp-tab-pane').forEach(pane => pane.classList.remove('active'));
        
        // Add active class to clicked tab and corresponding pane
        button.classList.add('active');
        const tabId = button.getAttribute('data-tab');
        document.getElementById(tabId).classList.add('active');
    });
});

// Dynamic floor and room fields
jQuery(document).ready(function($) {
    $('#floor_count').on('change', function() {
        var count = parseInt($(this).val()) || 1;
        var container = $('#hbp_floor_container');
        container.empty();
        for (var i = 1; i <= count; i++) {
            var floorHtml = '<div class="hbp_floor_section">' +
                '<h3>Floor ' + i + '</h3>' +
                '<div class="hbp-form-group">' +
                '<label>Number of Rooms <span class="required">*</span></label>' +
                '<input type="number" name="rooms_' + i + '" value="1" min="1" class="small-text" required>' +
                '</div>' +
                '<div class="hbp_room_section">' +
                '<h4>Room 1</h4>' +
                '<div class="hbp-form-group">' +
                '<label>Yearly Price (₹)</label>' +
                '<input type="number" step="0.01" name="yearly_price_' + i + '_1" value="0" min="0" class="small-text">' +
                '</div>' +
                '<div class="hbp-form-group">' +
                '<label>Monthly Price (₹)</label>' +
                '<input type="number" step="0.01" name="monthly_price_' + i + '_1" value="0" min="0" class="small-text">' +
                '</div>' +
                '<div class="hbp-form-group">' +
                '<label>Daily Price (₹) <span class="required">*</span></label>' +
                '<input type="number" step="0.01" name="daily_price_' + i + '_1" value="0" min="0" class="small-text" required>' +
                '</div>' +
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
                '<div class="hbp-form-group">' +
                '<label>Yearly Price (₹)</label>' +
                '<input type="number" step="0.01" name="yearly_price_' + floorNum + '_' + i + '" value="0" min="0" class="small-text">' +
                '</div>' +
                '<div class="hbp-form-group">' +
                '<label>Monthly Price (₹)</label>' +
                '<input type="number" step="0.01" name="monthly_price_' + floorNum + '_' + i + '" value="0" min="0" class="small-text">' +
                '</div>' +
                '<div class="hbp-form-group">' +
                '<label>Daily Price (₹) <span class="required">*</span></label>' +
                '<input type="number" step="0.01" name="daily_price_' + floorNum + '_' + i + '" value="0" min="0" class="small-text" required>' +
                '</div>' +
                '</div>';
            floorSection.append(roomHtml);
        }
    });

    $('#hbp_upload_gallery').on('click', function(e) {
        e.preventDefault();
        var frame = wp.media({
            title: 'Select Gallery Images',
            button: { text: 'Use these images' },
            multiple: true,
            library: { type: ['image/jpeg', 'image/png', 'image/gif'] }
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
<?php endif; ?>
</script>