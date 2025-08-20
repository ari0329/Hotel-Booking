<?php
if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="hbp-register-container">
    <form id="hbp-register-form" method="post">
        <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('hbp_auth_nonce')); ?>">
        <div class="hbp-form-group">
            <label for="name"><?php _e('Name', 'hotel-booking-plugin'); ?></label>
            <input type="text" id="name" name="name" required>
        </div>
        <div class="hbp-form-group">
            <label for="phone"><?php _e('Phone Number', 'hotel-booking-plugin'); ?></label>
            <input type="tel" id="phone" name="phone" required>
        </div>
        <div class="hbp-form-group">
            <label for="otp"><?php _e('OTP', 'hotel-booking-plugin'); ?></label>
            <input type="text" id="otp" name="otp" required>
            <small><?php _e('Enter 123456 for testing', 'hotel-booking-plugin'); ?></small>
        </div>
        <div class="hbp-form-group">
            <label for="email"><?php _e('Email', 'hotel-booking-plugin'); ?></label>
            <input type="email" id="email" name="email" required>
        </div>
        <div class="hbp-form-group">
            <label for="address"><?php _e('Address (Optional)', 'hotel-booking-plugin'); ?></label>
            <textarea id="address" name="address"></textarea>
        </div>
        <div class="hbp-form-group">
            <label for="password"><?php _e('Password', 'hotel-booking-plugin'); ?></label>
            <input type="password" id="password" name="password" required>
        </div>
        <button type="submit" class="hbp-button"><?php _e('Register', 'hotel-booking-plugin'); ?></button>
    </form>
</div>

<style>
.hbp-register-container {
    max-width: 400px;
    margin: 20px auto;
    padding: 20px;
    background: #f9f9f9;
    border-radius: 8px;
    box-shadow: 0 0 10px rgba(0,0,0,0.1);
}
.hbp-form-group {
    margin-bottom: 15px;
}
.hbp-form-group label {
    display: block;
    margin-bottom: 5px;
    font-weight: bold;
}
.hbp-form-group input,
.hbp-form-group textarea {
    width: 100%;
    padding: 8px;
    border: 1px solid #ddd;
    border-radius: 4px;
}
.hbp-form-group textarea {
    height: 100px;
}
.hbp-button {
    background: #0073aa;
    color: #fff;
    padding: 10px 20px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    width: 100%;
}
.hbp-button:hover {
    background: #005177;
}
.hbp-message {
    padding: 10px;
    margin-bottom: 15px;
    border-radius: 4px;
    display: none;
}
.hbp-message.error {
    background: #f8d7da;
    color: #721c24;
}
.hbp-message.success {
    background: #d4edda;
    color: #155724;
}
.hbp-field-error {
    color: #dc3545;
    font-size: 12px;
    margin-top: 5px;
}
@media (max-width: 600px) {
    .hbp-register-container {
        padding: 15px;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('hbp-register-form');
    const nameInput = document.getElementById('name');
    const phoneInput = document.getElementById('phone');
    const otpInput = document.getElementById('otp');
    const emailInput = document.getElementById('email');
    const passwordInput = document.getElementById('password');
    const submitBtn = form.querySelector('.hbp-button');

    // Form validation
    function validateForm() {
        const name = nameInput.value.trim();
        const phone = phoneInput.value.trim();
        const otp = otpInput.value.trim();
        const password = passwordInput.value.trim();
        const email = emailInput.value.trim();
        const phoneRegex = /^\+?[\d\s\-\(\)]{10,}$/;
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        let isValid = true;

        // Name validation
        if (!name) {
            showFieldError(nameInput, 'Name is required');
            isValid = false;
        } else {
            clearFieldError(nameInput);
        }

        // Phone validation
        if (!phone) {
            showFieldError(phoneInput, 'Phone number is required');
            isValid = false;
        } else if (!phoneRegex.test(phone)) {
            showFieldError(phoneInput, 'Please enter a valid phone number');
            isValid = false;
        } else {
            clearFieldError(phoneInput);
        }

        // OTP validation
        if (!otp) {
            showFieldError(otpInput, 'OTP is required');
            isValid = false;
        } else if (otp !== '123456') {
            showFieldError(otpInput, 'Invalid OTP. Please use 123456.');
            isValid = false;
        } else {
            clearFieldError(otpInput);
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

        // Email validation (optional)
        if (email && !emailRegex.test(email)) {
            showFieldError(emailInput, 'Please enter a valid email');
            isValid = false;
        } else {
            clearFieldError(emailInput);
        }

        return isValid;
    }

    function showFieldError(input, message) {
        clearFieldError(input);
        input.style.borderColor = '#dc3545';
        const errorDiv = document.createElement('div');
        errorDiv.className = 'hbp-field-error';
        errorDiv.textContent = message;
        input.parentNode.appendChild(errorDiv);
    }

    function clearFieldError(input) {
        input.style.borderColor = '#ddd';
        const errorDiv = input.parentNode.querySelector('.hbp-field-error');
        if (errorDiv) {
            errorDiv.remove();
        }
    }

    // Real-time validation
    nameInput.addEventListener('blur', function() {
        if (this.value.trim()) {
            validateForm();
        }
    });

    phoneInput.addEventListener('blur', function() {
        if (this.value.trim()) {
            validateForm();
        }
    });

    otpInput.addEventListener('blur', function() {
        if (this.value.trim()) {
            validateForm();
        }
    });

    passwordInput.addEventListener('blur', function() {
        if (this.value.trim()) {
            validateForm();
        }
    });

    emailInput.addEventListener('blur', function() {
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
        submitBtn.innerHTML = '<span>Registering...</span>';

        const formData = new FormData(form);
        formData.append('action', 'hbp_register');

        fetch(hbp_auth.ajax_url, {
            method: 'POST',
            body: formData,
            headers: {
                'X-WP-Nonce': formData.get('nonce'),
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            form.classList.remove('loading');
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<span>Register</span>';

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
                errorDiv.innerHTML = '<p>' + data.data.message + (data.data.field ? ` (${data.data.field})` : '') + '</p>';
                form.parentNode.insertBefore(errorDiv, form);
            }
        })
        .catch(error => {
            form.classList.remove('loading');
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<span>Register</span>';

            const errorDiv = document.createElement('div');
            errorDiv.className = 'hbp-message hbp-error';
            errorDiv.innerHTML = '<p>An error occurred during registration. Please try again.</p>';
            form.parentNode.insertBefore(errorDiv, form);
        });
    });

    // Focus first empty field on page load
    if (!nameInput.value.trim()) {
        nameInput.focus();
    } else if (!phoneInput.value.trim()) {
        phoneInput.focus();
    } else if (!otpInput.value.trim()) {
        otpInput.focus();
    } else if (!passwordInput.value.trim()) {
        passwordInput.focus();
    }
});
</script>