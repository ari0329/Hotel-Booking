<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Check if user is already logged in
if (Hotel_Booking_Auth::is_user_logged_in()) {
    wp_safe_redirect(home_url('/hbp_dashboard'));
    exit;
}

// Get messages from URL parameters
$error = isset($_GET['error']) ? sanitize_text_field($_GET['error']) : '';
$success = isset($_GET['success']) ? sanitize_text_field($_GET['success']) : '';

// Preserve form data on error
$phone_value = isset($_POST['phone']) ? sanitize_text_field($_POST['phone']) : '';
$email_value = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
?>

<div class="hbp-login-wrap">
    <div class="hbp-login-container">
        <h2>Login to Your Account</h2>
        
        <!-- Message Display -->
        <?php if ($error): ?>
            <div class="hbp-message hbp-error">
                <p><?php echo esc_html($error); ?></p>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="hbp-message hbp-success">
                <p><?php echo esc_html($success); ?></p>
            </div>
        <?php endif; ?>

        <!-- Login Form -->
        <form id="hbp-login-form" method="post" action="" autocomplete="on">
            <?php wp_nonce_field('hbp_login_action', 'hbp_login_nonce'); ?>
            <input type="hidden" name="hbp_login_submit" value="1">
            
            <div class="hbp-form-group">
                <label for="user_phone">Phone Number</label>
                <input 
                    type="tel" 
                    id="user_phone" 
                    name="phone" 
                    value="<?php echo esc_attr($phone_value); ?>"
                    placeholder="Enter your phone number"
                    autocomplete="tel"
                >
                <small class="hbp-field-note">Enter the phone number you used to register</small>
            </div>

            <div class="hbp-form-group">
                <label for="user_email">Email (Optional)</label>
                <input 
                    type="email" 
                    id="user_email" 
                    name="email" 
                    value="<?php echo esc_attr($email_value); ?>"
                    placeholder="Enter your email"
                    autocomplete="email"
                >
                <small class="hbp-field-note">Enter the email you used to register (optional)</small>
            </div>

            <div class="hbp-form-group">
                <label for="user_password">Password</label>
                <input 
                    type="password" 
                    id="user_password" 
                    name="password"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >
                <small class="hbp-field-note">Minimum 6 characters</small>
            </div>

            <div class="hbp-form-group">
                <button type="submit" class="hbp-login-btn">
                    <span>Login</span>
                </button>
            </div>

            <div class="hbp-form-links">
                <p>Don't have an account? <a href="<?php echo esc_url(home_url('/hbp_registration')); ?>">Register here</a></p>
            </div>
        </form>

        <!-- Additional Info -->
        <div class="hbp-login-info">
            <h3>Why Login?</h3>
            <ul>
                <li>View your booking history</li>
                <li>Manage your reservations</li>
                <li>Quick booking with saved details</li>
                <li>Exclusive member offers</li>
            </ul>
        </div>
    </div>
</div>

<style>
.hbp-login-wrap {
    max-width: 500px;
    margin: 40px auto;
    padding: 20px;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
}

.hbp-login-container {
    background: #ffffff;
    border-radius: 8px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
    padding: 40px;
}

.hbp-login-container h2 {
    text-align: center;
    margin-bottom: 30px;
    color: #333;
    font-size: 28px;
    font-weight: 600;
}

/* Message Styles */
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

/* Form Styles */
.hbp-form-group {
    margin-bottom: 25px;
}

.hbp-form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 600;
    color: #555;
    font-size: 14px;
}

.hbp-form-group input {
    width: 100%;
    padding: 12px 16px;
    border: 2px solid #e1e5e9;
    border-radius: 6px;
    font-size: 16px;
    transition: border-color 0.3s ease, box-shadow 0.3s ease;
    box-sizing: border-box;
}

.hbp-form-group input:focus {
    outline: none;
    border-color: #0073aa;
    box-shadow: 0 0 0 3px rgba(0, 115, 170, 0.1);
}

.hbp-form-group input:invalid {
    border-color: #dc3545;
}

.hbp-field-note {
    display: block;
    margin-top: 5px;
    color: #666;
    font-size: 12px;
}

/* Button Styles */
.hbp-login-btn {
    width: 100%;
    padding: 14px;
    background: linear-gradient(135deg, #0073aa 0%, #005177 100%);
    color: white;
    border: none;
    border-radius: 6px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.hbp-login-btn:hover {
    background: linear-gradient(135deg, #005177 0%, #004058 100%);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 115, 170, 0.3);
}

.hbp-login-btn:active {
    transform: translateY(0);
}

.hbp-login-btn:disabled {
    background: #ccc;
    cursor: not-allowed;
    transform: none;
}

/* Links */
.hbp-form-links {
    text-align: center;
    margin-top: 30px;
    padding-top: 20px;
    border-top: 1px solid #e1e5e9;
}

.hbp-form-links p {
    margin: 10px 0;
    color: #666;
}

.hbp-form-links a {
    color: #0073aa;
    text-decoration: none;
    font-weight: 500;
}

.hbp-form-links a:hover {
    text-decoration: underline;
}

/* Info Section */
.hbp-login-info {
    margin-top: 30px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 6px;
}

.hbp-login-info h3 {
    margin-bottom: 15px;
    color: #333;
    font-size: 18px;
}

.hbp-login-info ul {
    list-style: none;
    padding: 0;
    margin: 0;
}

.hbp-login-info li {
    padding: 5px 0;
    color: #666;
    position: relative;
    padding-left: 20px;
}

.hbp-login-info li:before {
    content: "✓";
    color: #28a745;
    font-weight: bold;
    position: absolute;
    left: 0;
}

/* Responsive Design */
@media (max-width: 768px) {
    .hbp-login-wrap {
        margin: 20px;
        padding: 10px;
    }
    
    .hbp-login-container {
        padding: 25px;
    }
    
    .hbp-login-container h2 {
        font-size: 24px;
    }
}

/* Loading State */
.hbp-login-form.loading .hbp-login-btn {
    background: #ccc;
    cursor: not-allowed;
}

.hbp-login-form.loading .hbp-login-btn:after {
    content: "";
    position: absolute;
    top: 50%;
    left: 50%;
    width: 20px;
    height: 20px;
    margin: -10px 0 0 -10px;
    border: 2px solid #fff;
    border-top: 2px solid transparent;
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('hbp-login-form');
    const phoneInput = document.getElementById('user_phone');
    const emailInput = document.getElementById('user_email');
    const passwordInput = document.getElementById('user_password');
    const submitBtn = form.querySelector('.hbp-login-btn');
    
    // Form validation
    function validateForm() {
        const phone = phoneInput.value.trim();
        const email = emailInput.value.trim();
        const password = passwordInput.value.trim();
        
        let isValid = true;
        
        // Phone or email validation (at least one required)
        if (!phone && !email) {
            showFieldError(phoneInput, 'Phone number or email is required');
            showFieldError(emailInput, 'Phone number or email is required');
            isValid = false;
        } else if (phone && !/^\+?[\d\s\-\(\)]{10,}$/.test(phone)) {
            showFieldError(phoneInput, 'Please enter a valid phone number');
            isValid = false;
        } else if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            showFieldError(emailInput, 'Please enter a valid email address');
            isValid = false;
        } else {
            clearFieldError(phoneInput);
            clearFieldError(emailInput);
        }
        
        // Password validation
        if (!password) {
            showFieldError(passwordInput, 'Password is required');
            isValid = false;
        } else if (password.length < 6) {
            showFieldError(passwordInput, 'Password must be at least 6 characters');
            isValid = false;
        } else {
            clearFieldError(passwordInput);
        }
        
        return isValid;
    }
    
    function showFieldError(input, message) {
        clearFieldError(input);
        input.style.borderColor = '#dc3545';
        const errorDiv = document.createElement('div');
        errorDiv.className = 'hbp-field-error';
        errorDiv.textContent = message;
        errorDiv.style.color = '#dc3545';
        errorDiv.style.fontSize = '12px';
        errorDiv.style.marginTop = '5px';
        input.parentNode.appendChild(errorDiv);
    }
    
    function clearFieldError(input) {
        input.style.borderColor = '#e1e5e9';
        const errorDiv = input.parentNode.querySelector('.hbp-field-error');
        if (errorDiv) {
            errorDiv.remove();
        }
    }
    
    // Real-time validation
    phoneInput.addEventListener('blur', function() {
        if (this.value.trim()) {
            validateForm();
        }
    });
    
    emailInput.addEventListener('blur', function() {
        if (this.value.trim()) {
            validateForm();
        }
    });
    
    passwordInput.addEventListener('blur', function() {
        if (this.value.trim()) {
            validateForm();
        }
    });
    
    // AJAX form submission
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        
        if (!validateForm()) {
            return false;
        }
        
        // Show loading state
        form.classList.add('loading');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span>Logging in...</span>';
        
        const formData = new FormData(form);
        formData.append('action', 'hbp_login');
        
        fetch(hbp_auth.ajax_url, {
            method: 'POST',
            body: formData,
            headers: {
                'X-WP-Nonce': formData.get('hbp_login_nonce')
            }
        })
        .then(response => response.json())
        .then(data => {
            form.classList.remove('loading');
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<span>Login</span>';
            
            if (data.success) {
                const successDiv = document.createElement('div');
                successDiv.className = 'hbp-message hbp-success';
                successDiv.innerHTML = '<p>' + data.data.message + '</p>';
                form.parentNode.insertBefore(successDiv, form);
                
                // Redirect after short delay to show success message
                setTimeout(() => {
                    window.location.href = data.data.redirect;
                }, 1000);
            } else {
                const errorDiv = document.createElement('div');
                errorDiv.className = 'hbp-message hbp-error';
                errorDiv.innerHTML = '<p>' + data.data.message + '</p>';
                form.parentNode.insertBefore(errorDiv, form);
                
                // Clear password field
                passwordInput.value = '';
                passwordInput.focus();
            }
        })
        .catch(error => {
            form.classList.remove('loading');
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<span>Login</span>';
            
            const errorDiv = document.createElement('div');
            errorDiv.className = 'hbp-message hbp-error';
            errorDiv.innerHTML = '<p>Network error occurred. Please try again.</p>';
            form.parentNode.insertBefore(errorDiv, form);
        });
    });
    
    // Focus first empty field on page load
    if (!phoneInput.value.trim() && !emailInput.value.trim()) {
        phoneInput.focus();
    } else if (!passwordInput.value.trim()) {
        passwordInput.focus();
    }
});
</script>
<?php