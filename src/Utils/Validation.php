<?php
namespace SSD\Utils;

class Validation {
    public static function validateUsername($username) {
        if (empty($username) || strlen($username) < 3) {
            throw new \InvalidArgumentException('Username must be at least 3 characters long');
        }
        
        if (!preg_match('/^[a-zA-Z0-9._-]+$/', $username)) {
            throw new \InvalidArgumentException('Username can only contain letters, numbers, dots, dashes and underscores');
        }
        
        return true;
    }
    
    public static function validatePassword($password) {
        if (empty($password) || strlen($password) < 8) {
            throw new \InvalidArgumentException('Password must be at least 8 characters long');
        }
        
        if (!preg_match('/[A-Z]/', $password) || 
            !preg_match('/[a-z]/', $password) || 
            !preg_match('/[0-9]/', $password)) {
            throw new \InvalidArgumentException('Password must contain at least one uppercase letter, one lowercase letter and one number');
        }
        
        return true;
    }
    
    public static function validateEmail($email) {
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid email address');
        }
        
        return true;
    }
    
    public static function validateRegistration($data) {
        if (!is_array($data)) {
            throw new \InvalidArgumentException('Registration data must be an array');
        }
        
        $required = ['username', 'email', 'password', 'first_name', 'last_name'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new \InvalidArgumentException("Field '$field' is required");
            }
        }
        
        self::validateUsername($data['username']);
        self::validateEmail($data['email']);
        self::validatePassword($data['password']);
        
        return true;
    }
    
    public static function sanitizeInput($input) {
        if (is_array($input)) {
            foreach ($input as $key => $value) {
                $input[$key] = self::sanitizeInput($value);
            }
            return $input;
        }
        
        return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
    }
    
    public static function validateDate($date, $format = 'Y-m-d') {
        $d = \DateTime::createFromFormat($format, $date);
        return $d && $d->format($format) === $date;
    }
    
    public static function validateNumber($number, $min = null, $max = null) {
        if (!is_numeric($number)) {
            return false;
        }
        
        if ($min !== null && $number < $min) {
            return false;
        }
        
        if ($max !== null && $number > $max) {
            return false;
        }
        
        return true;
    }
}