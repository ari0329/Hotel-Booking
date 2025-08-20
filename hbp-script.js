document.addEventListener('DOMContentLoaded', function() {
    console.log('Hotel Booking Plugin JS loaded');

    // Helper function to display messages
    function displayMessage(container, message, type) {
        let messageContainer = container.querySelector('.hbp-message');
        if (!messageContainer) {
            messageContainer = document.createElement('div');
            messageContainer.className = 'hbp-message';
            container.prepend(messageContainer);
        }
        messageContainer.className = `hbp-message hbp-${type}`;
        messageContainer.innerHTML = `<p>${message}</p>`;
        setTimeout(() => {
            if (messageContainer.parentNode) {
                messageContainer.style.animation = 'slideOut 0.3s ease-out';
                setTimeout(() => messageContainer.remove(), 300);
            }
        }, 5000);
    }

    // Helper function to show field errors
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

    // Helper function to clear field errors
    function clearFieldError(input) {
        input.style.borderColor = '#e1e5e9';
        const errorDiv = input.parentNode.querySelector('.hbp-field-error');
        if (errorDiv) errorDiv.remove();
    }

    // Handle Book Now button clicks
    const bookButtons = document.querySelectorAll('.hbp-book-btn, .hbp-book-btn-list');
    bookButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            if (button.style.cursor === 'not-allowed') return;

            const bookingUrl = button.getAttribute('href');
            const formData = new FormData();
            formData.append('action', 'hbp_check_session');
            formData.append('nonce', hbp_auth.nonce);

            fetch(hbp_auth.ajax_url, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-WP-Nonce': formData.get('nonce')
                }
            })
            .then(response => {
                if (!response.ok) throw new Error('Network response was not ok');
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // User is logged in, redirect to booking page
                    window.location.href = bookingUrl;
                } else {
                    // User is not logged in, redirect to login page
                    window.location.href = hbp_urls.login_url;
                }
            })
            .catch(error => {
                console.error('Session check error:', error);
                displayMessage(document.body, 'An error occurred while verifying your session. Please try again.', 'error');
            });
        });
    });

    // Login form logic
    const loginForm = document.querySelector('#hbp-login-form');
    if (loginForm) {
        const phoneInput = loginForm.querySelector('#user_phone');
        const passwordInput = loginForm.querySelector('#user_password');
        const submitBtn = loginForm.querySelector('.hbp-login-btn');

        function validateLoginForm() {
            const phone = phoneInput.value.trim();
            const password = passwordInput.value.trim();
            let isValid = true;

            if (!phone) {
                showFieldError(phoneInput, 'Phone number is required');
                isValid = false;
            } else if (!/^\+?[\d\s\-\(\)]{10,}$/.test(phone)) {
                showFieldError(phoneInput, 'Please enter a valid phone number');
                isValid = false;
            } else {
                clearFieldError(phoneInput);
            }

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

        phoneInput.addEventListener('blur', function() {
            if (this.value.trim()) validateLoginForm();
        });

        passwordInput.addEventListener('blur', function() {
            if (this.value.trim()) validateLoginForm();
        });

        loginForm.addEventListener('submit', function(e) {
            e.preventDefault();
            if (!validateLoginForm()) return;

            loginForm.classList.add('loading');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span>Logging in...</span>';

            const formData = new FormData(loginForm);
            formData.append('action', 'hbp_login');

            fetch(hbp_auth.ajax_url, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-WP-Nonce': formData.get('hbp_login_nonce')
                }
            })
            .then(response => {
                if (!response.ok) throw new Error('Network response was not ok');
                return response.json();
            })
            .then(data => {
                loginForm.classList.remove('loading');
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<span>Login</span>';

                if (data.success) {
                    displayMessage(loginForm, data.data.message, 'success');
                    setTimeout(() => {
                        window.location.href = data.data.redirect;
                    }, 1000);
                } else {
                    displayMessage(loginForm, data.data.message + (data.data.field ? ` (${data.data.field})` : ''), 'error');
                    passwordInput.value = '';
                    passwordInput.focus();
                }
            })
            .catch(error => {
                loginForm.classList.remove('loading');
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<span>Login</span>';
                displayMessage(loginForm, 'Network error occurred. Please try again.', 'error');
            });
        });

        if (!phoneInput.value.trim()) {
            phoneInput.focus();
        } else if (!passwordInput.value.trim()) {
            passwordInput.focus();
        }
    }
    // Profile form logic
    const profileForm = document.querySelector('#hbp-profile-form');
    if (profileForm) {
        const nameInput = profileForm.querySelector('#user_name');
        const submitBtn = profileForm.querySelector('button[type="submit"]');

        profileForm.addEventListener('submit', function(e) {
            e.preventDefault();
            if (!nameInput.value.trim()) {
                displayMessage(profileForm, 'Name is required', 'error');
                return;
            }

            profileForm.classList.add('loading');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span>Updating...</span>';

            const formData = new FormData(profileForm);
            formData.append('action', 'hbp_update_profile');
            formData.append('nonce', hbp_auth.nonce);

            fetch(hbp_auth.ajax_url, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-WP-Nonce': hbp_auth.nonce
                }
            })
            .then(response => {
                if (!response.ok) throw new Error('Network response was not ok');
                return response.json();
            })
            .then(data => {
                profileForm.classList.remove('loading');
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<span>Update Profile</span>';

                if (data.success) {
                    displayMessage(profileForm, data.data.message, 'success');
                    setTimeout(() => {
                        window.location.reload();
                    }, 1000);
                } else {
                    displayMessage(profileForm, data.data?.message || 'Unknown error', 'error');
                }
            })
            .catch(error => {
                profileForm.classList.remove('loading');
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<span>Update Profile</span>';
                displayMessage(profileForm, 'An error occurred while updating the profile. Please try again.', 'error');
            });
        });
    }

    // Dashboard notification logic
    const dashboardWrap = document.querySelector('.hbp-dashboard-wrap');
    if (dashboardWrap) {
        const notifications = dashboardWrap.querySelectorAll('.hbp-notification');
        notifications.forEach(notification => {
            const closeBtn = notification.querySelector('.hbp-notification-close');
            if (closeBtn) {
                closeBtn.addEventListener('click', function() {
                    notification.style.animation = 'slideOut 0.3s ease-out';
                    setTimeout(() => {
                        if (notification.parentNode) notification.remove();
                    }, 300);
                });
            }
        });

        // Check session validity
        const formData = new FormData();
        formData.append('action', 'hbp_check_session');
        formData.append('nonce', hbp_auth.nonce);

        fetch(hbp_auth.ajax_url, {
            method: 'POST',
            body: formData,
            headers: {
                'X-WP-Nonce': hbp_auth.nonce
            }
        })
        .then(response => {
            if (!response.ok) throw new Error('Network response was not ok');
            return response.json();
        })
        .then(data => {
            if (!data.success) {
                displayMessage(dashboardWrap, 'Your session has expired. Please log in again.', 'error');
                setTimeout(() => {
                    window.location.href = hbp_urls.login_url;
                }, 2000);
            }
        })
        .catch(error => {
            console.error('Session check error:', error);
            displayMessage(dashboardWrap, 'An error occurred while verifying your session. Please try again.', 'error');
        });

        // Clean URL parameters
        if (window.location.search.includes('success=') || window.location.search.includes('error=')) {
            const url = new URL(window.location);
            url.searchParams.delete('success');
            url.searchParams.delete('error');
            window.history.replaceState({}, document.title, url.pathname);
        }
    }

    console.log('Hotel Booking Plugin JS initialized');

    // Add slideOut animation
    const style = document.createElement('style');
    style.textContent = `
        @keyframes slideOut {
            from { transform: translateY(0); opacity: 1; }
            to { transform: translateY(-10px); opacity: 0; }
        }
    `;
    document.head.appendChild(style);
});