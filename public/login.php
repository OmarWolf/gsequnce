<?php
//public/login.php
// Debug mode
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Simple autoloader
spl_autoload_register(function ($class) {
    $prefix = 'SSD\\';
    $base_dir = __DIR__ . '/../config/';
    
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    
    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
    
    if (file_exists($file)) {
        require $file;
    }
});

// Include config classes
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Auth.php';

use SSD\Config\Auth;

$auth = new Auth();

$error = '';
$success = '';

// Handle login form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        $error = 'Please enter email and password';
    } else {
        $result = $auth->login($email, $password);
        
        if ($result['success']) {
            header('Location: index.php');
            exit;
        } else {
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Secure Authentication · SSD Enterprise</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="assets/images/logo.svg">
    <link rel="mask-icon" href="assets/images/logo.svg" color="#6366F1">
    <link rel="apple-touch-icon" href="assets/images/logo.svg">
    
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        /* ===== MODERN RESET + PREMIUM AUTH STYLES ===== */
        *,
        *::before,
        *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        :root {
            --primary: #6366f1;
            --primary-dark: #4f52e0;
            --primary-glow: rgba(99, 102, 241, 0.5);
            --surface: rgba(15, 23, 42, 0.65);
            --surface-light: rgba(255, 255, 255, 0.05);
            --border-light: rgba(255, 255, 255, 0.08);
            --border-medium: rgba(255, 255, 255, 0.12);
            --text-primary: rgba(255, 255, 255, 0.96);
            --text-secondary: rgba(255, 255, 255, 0.7);
            --text-muted: rgba(255, 255, 255, 0.45);
            --success: #10b981;
            --error: #ef4444;
            --warning: #f59e0b;
            --elegant-transition: all 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94);
        }

        body, html {
            margin: 0;
            padding: 0;
            width: 100%;
            min-height: 100vh;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #030712;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            color: var(--text-primary);
        }

        /* ===== PREMIUM BACKGROUND ===== */
        .hero-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            z-index: 1;
            background-image: url('assets/images/back1.svg');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            filter: blur(8px) brightness(0.75) saturate(1.3);
            -webkit-filter: blur(8px) brightness(0.75) saturate(1.3);
            transform: scale(1.05);
            -webkit-transform: scale(1.05);
            transition: filter 0.3s ease;
            -webkit-transition: -webkit-filter 0.3s ease;
        }

        .glass-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 2;
            background: radial-gradient(circle at 50% 40%, rgba(12, 20, 35, 0.5) 0%, rgba(6, 12, 25, 0.8) 100%);
            backdrop-filter: blur(12px) saturate(180%);
            -webkit-backdrop-filter: blur(12px) saturate(180%);
        }

        /* ===== FLOATING ORBS ===== */
        .orb {
            position: fixed;
            width: 50vh;
            height: 50vh;
            min-width: 400px;
            min-height: 400px;
            border-radius: 50%;
            background: var(--primary);
            filter: blur(120px);
            -webkit-filter: blur(120px);
            opacity: 0.15;
            z-index: 3;
            mix-blend-mode: soft-light;
            -webkit-mix-blend-mode: soft-light;
            animation: orb-float 25s infinite alternate ease-in-out;
            -webkit-animation: orb-float 25s infinite alternate ease-in-out;
        }

        .orb.second {
            width: 70vh;
            height: 70vh;
            background: #8b5cf6;
            opacity: 0.1;
            bottom: -25vh;
            right: -15vw;
            filter: blur(140px);
            -webkit-filter: blur(140px);
            animation-delay: -7s;
            -webkit-animation-delay: -7s;
            animation-duration: 30s;
            -webkit-animation-duration: 30s;
        }

        .orb.third {
            width: 45vh;
            height: 45vh;
            background: #3b82f6;
            opacity: 0.08;
            top: -10vh;
            right: -5vw;
            filter: blur(100px);
            -webkit-filter: blur(100px);
            animation-delay: -3s;
            -webkit-animation-delay: -3s;
            animation-duration: 20s;
            -webkit-animation-duration: 20s;
        }

        @keyframes orb-float {
            0% { transform: translate(-10%, -5%) scale(1); }
            100% { transform: translate(15%, 15%) scale(1.3); }
        }

        @-webkit-keyframes orb-float {
            0% { -webkit-transform: translate(-10%, -5%) scale(1); }
            100% { -webkit-transform: translate(15%, 15%) scale(1.3); }
        }

        /* ===== MAIN CARD – PREMIUM GLASS ===== */
        .auth-card {
            position: relative;
            z-index: 20;
            width: 460px;
            max-width: 94%;
            background: var(--surface);
            backdrop-filter: blur(16px) saturate(200%);
            -webkit-backdrop-filter: blur(16px) saturate(200%);
            border-radius: 36px;
            border: 1px solid var(--border-light);
            box-shadow: 0 30px 50px -20px rgba(0, 0, 0, 0.6), 0 0 0 1px rgba(255, 255, 255, 0.02) inset;
            padding: 2.5rem 2rem;
            animation: card-appear 0.7s cubic-bezier(0.2, 0.9, 0.3, 1);
            -webkit-animation: card-appear 0.7s cubic-bezier(0.2, 0.9, 0.3, 1);
        }

        @keyframes card-appear {
            0% { opacity: 0; transform: translateY(20px) scale(0.96); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }

        @-webkit-keyframes card-appear {
            0% { opacity: 0; -webkit-transform: translateY(20px) scale(0.96); }
            100% { opacity: 1; -webkit-transform: translateY(0) scale(1); }
        }

        /* ===== LOGO SECTION ===== */
        .logo-container {
            text-align: center;
            margin-bottom: 2rem;
            position: relative;
        }

        .logo-wrapper {
            position: relative;
            display: inline-block;
        }

        .logo-ring {
            position: absolute;
            top: -15px;
            left: -15px;
            right: -15px;
            bottom: -15px;
            border-radius: 50%;
            border: 1.5px dashed rgba(99, 102, 241, 0.3);
            animation: slow-spin 30s linear infinite;
            -webkit-animation: slow-spin 30s linear infinite;
        }

        .logo-ring-inner {
            position: absolute;
            top: -8px;
            left: -8px;
            right: -8px;
            bottom: -8px;
            border-radius: 50%;
            border: 1px solid rgba(255, 255, 255, 0.05);
        }

        @keyframes slow-spin {
            to { transform: rotate(360deg); }
        }

        @-webkit-keyframes slow-spin {
            to { -webkit-transform: rotate(360deg); }
        }

        .logo-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, rgba(99, 102, 241, 0.2), rgba(139, 92, 246, 0.2));
            border-radius: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.2rem;
            backdrop-filter: blur(4px);
            -webkit-backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.3);
        }

        .logo-icon i {
            font-size: 2.5rem;
            color: white;
            text-shadow: 0 0 20px var(--primary-glow);
        }

        h1 {
            font-size: 1.75rem;
            font-weight: 600;
            letter-spacing: -0.5px;
            margin-bottom: 0.25rem;
            color: #fff;
            background: linear-gradient(to right, #fff, #e0e7ff);
            background-clip: text;
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .subtitle {
            color: var(--text-secondary);
            font-size: 0.9rem;
            font-weight: 400;
        }

        /* ===== FORM STYLES ===== */
        .form-group {
            margin-bottom: 1.25rem;
        }

        .form-label {
            display: block;
            font-size: 0.8rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: var(--text-secondary);
            margin-bottom: 0.5rem;
        }

        .input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-icon {
            position: absolute;
            left: 1rem;
            color: var(--text-muted);
            font-size: 1rem;
            z-index: 1;
        }

        .form-input {
            width: 100%;
            padding: 0.85rem 1rem 0.85rem 2.75rem;
            background: rgba(0, 0, 0, 0.25);
            border: 1px solid var(--border-medium);
            border-radius: 16px;
            color: var(--text-primary);
            font-size: 0.95rem;
            transition: var(--elegant-transition);
            -webkit-transition: var(--elegant-transition);
            backdrop-filter: blur(4px);
            -webkit-backdrop-filter: blur(4px);
            font-family: 'Inter', sans-serif;
        }

        .form-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-glow);
            background: rgba(0, 0, 0, 0.35);
        }

        .form-input::placeholder {
            color: var(--text-muted);
            font-weight: 300;
        }

        .form-input::-webkit-input-placeholder {
            color: var(--text-muted);
            font-weight: 300;
        }

        .form-input::-moz-placeholder {
            color: var(--text-muted);
            font-weight: 300;
        }

        .form-input:-ms-input-placeholder {
            color: var(--text-muted);
            font-weight: 300;
        }

        .password-toggle {
            position: absolute;
            right: 1rem;
            background: transparent;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            transition: var(--elegant-transition);
            -webkit-transition: var(--elegant-transition);
            padding: 0.25rem;
        }

        .password-toggle:hover {
            color: var(--text-secondary);
        }

        /* ===== CHECKBOX STYLES ===== */
        .checkbox-wrapper {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin: 1.25rem 0;
        }

        .checkbox-wrapper input[type="checkbox"] {
            width: 18px;
            height: 18px;
            background: rgba(0, 0, 0, 0.25);
            border: 1px solid var(--border-medium);
            border-radius: 5px;
            cursor: pointer;
            accent-color: var(--primary);
        }

        .checkbox-wrapper label {
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        /* ===== BUTTON STYLES ===== */
        .btn-login {
            width: 100%;
            padding: 0.95rem;
            background: linear-gradient(135deg, var(--primary), #8b5cf6);
            border: none;
            border-radius: 16px;
            color: white;
            font-weight: 600;
            font-size: 1rem;
            letter-spacing: 1px;
            cursor: pointer;
            transition: var(--elegant-transition);
            -webkit-transition: var(--elegant-transition);
            position: relative;
            overflow: hidden;
            box-shadow: 0 8px 20px rgba(99, 102, 241, 0.3);
            margin-top: 0.5rem;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            -webkit-transform: translateY(-2px);
            box-shadow: 0 12px 30px rgba(99, 102, 241, 0.4);
        }

        .btn-login:active {
            transform: translateY(0);
            -webkit-transform: translateY(0);
        }

        /* ===== MESSAGE ALERTS ===== */
        .alert {
            padding: 1rem;
            border-radius: 16px;
            margin-bottom: 1.5rem;
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.9rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.15);
            color: #fecaca;
            border-left: 4px solid var(--error);
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.15);
            color: #d1fae5;
            border-left: 4px solid var(--success);
        }

        .alert i {
            font-size: 1.1rem;
        }

        /* ===== DEMO CREDENTIALS ===== */
        .demo-box {
            background: var(--surface-light);
            border-radius: 20px;
            padding: 1.25rem;
            margin-top: 1.75rem;
            border: 1px solid var(--border-light);
            backdrop-filter: blur(4px);
            -webkit-backdrop-filter: blur(4px);
        }

        .demo-title {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 2px;
            color: var(--text-muted);
            margin-bottom: 0.75rem;
        }

        .demo-credentials {
            display: flex;
            flex-direction: column;
            gap: 0.4rem;
            font-size: 0.85rem;
            color: var(--text-secondary);
        }

        .demo-credentials strong {
            color: var(--primary);
            font-weight: 600;
        }

        /* ===== FOOTER LINKS ===== */
        .footer-links {
            margin-top: 1.75rem;
            text-align: center;
            display: flex;
            justify-content: center;
            gap: 1.5rem;
        }

        .footer-link {
            color: var(--text-muted);
            text-decoration: none;
            font-size: 0.8rem;
            transition: var(--elegant-transition);
            -webkit-transition: var(--elegant-transition);
            display: flex;
            align-items: center;
            gap: 0.35rem;
        }

        .footer-link:hover {
            color: var(--text-secondary);
        }

        .copyright {
            margin-top: 1.75rem;
            text-align: center;
            color: var(--text-muted);
            font-size: 0.7rem;
            border-top: 1px solid var(--border-light);
            padding-top: 1.5rem;
            letter-spacing: 0.5px;
        }

        /* ===== DEBUG INFO (MINIMAL) ===== */
        .debug-badge {
            position: fixed;
            bottom: 1.5rem;
            left: 1.5rem;
            z-index: 30;
            background: rgba(0, 0, 0, 0.3);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            padding: 0.5rem 1rem;
            border-radius: 40px;
            border: 1px solid rgba(255, 255, 255, 0.05);
            color: var(--text-muted);
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .debug-badge i {
            color: var(--primary);
        }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 480px) {
            .auth-card {
                padding: 1.75rem 1.25rem;
                border-radius: 28px;
            }
            
            .orb {
                opacity: 0.08;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .orb, .logo-ring, .btn-login {
                animation: none;
                -webkit-animation: none;
            }
        }

        /* ===== FALLBACK FOR OLDER BROWSERS ===== */
        @supports not (backdrop-filter: blur(1px)) {
            .auth-card, .glass-overlay, .demo-box, .debug-badge {
                background: rgba(15, 23, 42, 0.95);
            }
            
            .logo-icon {
                background: linear-gradient(135deg, #6366f1, #8b5cf6);
            }
        }
    </style>
</head>
<body>

    <!-- 🖼️ Premium Background -->
    <div class="hero-backdrop" aria-hidden="true"></div>
    <div class="glass-overlay" aria-hidden="true"></div>
    
    <!-- ✨ Floating Orbs -->
    <div class="orb" aria-hidden="true" style="top: -15vh; left: -10vw;"></div>
    <div class="orb second" aria-hidden="true"></div>
    <div class="orb third" aria-hidden="true"></div>

    <!-- 🔷 MAIN AUTH CARD -->
    <main class="auth-card">
        <!-- Logo Section -->
        <div class="logo-container">
            <div class="logo-wrapper">
                <div class="logo-icon">
                    <i class="fas fa-shield-haltered"></i>
                </div>
                <div class="logo-ring"></div>
                <div class="logo-ring-inner"></div>
            </div>
            <h1>SSD Enterprise</h1>
            <div class="subtitle">Secure Authentication System</div>
        </div>

        <!-- Error Message -->
        <?php if ($error): ?>
        <div class="alert alert-error">
            <i class="fas fa-exclamation-circle"></i>
            <span><?= htmlspecialchars($error) ?></span>
        </div>
        <?php endif; ?>

        <!-- Success Message -->
        <?php if ($success): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <span><?= htmlspecialchars($success) ?></span>
        </div>
        <?php endif; ?>

        <!-- Login Form -->
        <form action="" method="POST">
            <div class="form-group">
                <label for="email" class="form-label">Email Address</label>
                <div class="input-wrapper">
                    <i class="fas fa-envelope input-icon"></i>
                    <input type="email" 
                           id="email" 
                           name="email" 
                           class="form-input" 
                           placeholder="name@ssd.ma"
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                           required 
                           autocomplete="email">
                </div>
            </div>

            <div class="form-group">
                <label for="password" class="form-label">Password</label>
                <div class="input-wrapper">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" 
                           id="password" 
                           name="password" 
                           class="form-input" 
                           placeholder="Enter your password"
                           required 
                           autocomplete="current-password">
                    <button type="button" class="password-toggle" onclick="togglePassword()">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
            </div>

            <div class="checkbox-wrapper">
                <input type="checkbox" id="remember" name="remember">
                <label for="remember">Remember this device</label>
            </div>

            <button type="submit" class="btn-login">
                <i class="fas fa-arrow-right-to-bracket" style="margin-right: 0.5rem;"></i>
                Sign In
            </button>
        </form>

        <!-- Demo Credentials (Stylized) -->
        <div class="demo-box">
            <div class="demo-title">
                <i class="fas fa-flask" style="margin-right: 0.5rem;"></i>
                Demo Access
            </div>
            <div class="demo-credentials">
                <div><strong>Email:</strong> super.admin@ssd.ma</div>
                <div><strong>Password:</strong> Admin123!</div>
            </div>
            <div style="margin-top: 0.75rem; color: var(--text-muted); font-size: 0.7rem; border-top: 1px solid var(--border-light); padding-top: 0.75rem;">
                <i class="fas fa-info-circle"></i> Use ?demo=1 to auto-fill
            </div>
        </div>

        <!-- Footer Links -->
        <div class="footer-links">
            <a href="#" class="footer-link">
                <i class="fas fa-question-circle"></i>
                Help
            </a>
            <a href="#" class="footer-link">
                <i class="fas fa-user-plus"></i>
                Request Account
            </a>
            <a href="#" class="footer-link">
                <i class="fas fa-shield"></i>
                Security
            </a>
        </div>

        <!-- Copyright -->
        <div class="copyright">
            &copy; <?= date('Y') ?> SSD Enterprise Management System
        </div>
    </main>

    <!-- Debug Badge (Minimal, elegant) -->
    <div class="debug-badge">
        <i class="fas fa-code"></i>
        <span>Debug Mode • XAMPP Logs</span>
    </div>

    <script>
        // Password Toggle
        function togglePassword() {
            'use strict';
            const password = document.getElementById('password');
            const button = event.currentTarget;
            const icon = button.querySelector('i');
            
            if (password.type === 'password') {
                password.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                password.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        // Auto-fill demo credentials
        window.addEventListener('DOMContentLoaded', function() {
            'use strict';
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('demo') === '1') {
                const emailInput = document.getElementById('email');
                const passwordInput = document.getElementById('password');
                
                if (emailInput && passwordInput) {
                    emailInput.value = 'super.admin@ssd.ma';
                    passwordInput.value = 'Admin123!';
                    
                    // Subtle highlight effect
                    const demoBox = document.querySelector('.demo-box');
                    if (demoBox) {
                        demoBox.style.borderColor = '#6366f1';
                        demoBox.style.transition = 'border-color 0.3s ease';
                        setTimeout(() => {
                            demoBox.style.borderColor = '';
                        }, 1000);
                    }
                }
            }
        });

        // Add smooth focus effect
        document.addEventListener('DOMContentLoaded', function() {
            'use strict';
            document.querySelectorAll('.form-input').forEach(input => {
                input.addEventListener('focus', function() {
                    const icon = this.parentElement.querySelector('.input-icon');
                    if (icon) {
                        icon.style.color = 'var(--primary)';
                        icon.style.transition = 'color 0.3s ease';
                    }
                });
                
                input.addEventListener('blur', function() {
                    const icon = this.parentElement.querySelector('.input-icon');
                    if (icon) {
                        icon.style.color = '';
                    }
                });
            });
        });
    </script>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</body>
</html>