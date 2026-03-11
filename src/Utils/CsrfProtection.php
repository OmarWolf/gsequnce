<?php
/**
 * CSRF Protection Utility
 * Provides CSRF token generation and validation
 */

namespace SSD\Utils;

class CsrfProtection {
    
    /**
     * Generate or get existing CSRF token
     */
    public static function getToken(): string {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        
        return $_SESSION['csrf_token'];
    }
    
    /**
     * Validate CSRF token
     */
    public static function validate(string $token): bool {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
    
    /**
     * Generate hidden input field with CSRF token
     */
    public static function tokenField(): string {
        return '<input type="hidden" name="csrf_token" value="' . self::getToken() . '">';
    }
    
    /**
     * Validate request CSRF token (throws exception if invalid)
     */
    public static function validateRequest(): void {
        $token = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
        
        if (!self::validate($token)) {
            throw new \Exception('Invalid CSRF token');
        }
    }
}

