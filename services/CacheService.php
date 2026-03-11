<?php
// src/Services/CacheService.php
namespace SSD\Services;

use PDO;

class CacheService {
    private $db;
    
    public function __construct(PDO $db) {
        $this->db = $db;
        $this->ensureCacheTableExists();
    }
    
    /**
     * Ensure the cache table exists
     */
    private function ensureCacheTableExists(): void {
        try {
            $this->db->query("SELECT 1 FROM cache LIMIT 1");
        } catch (\PDOException $e) {
            // Table doesn't exist, create it
            $sql = "
                CREATE TABLE IF NOT EXISTS `cache` (
                    `cache_key` VARCHAR(255) PRIMARY KEY,
                    `data` LONGTEXT NOT NULL,
                    `created_at` DATETIME NOT NULL,
                    `expires_at` DATETIME NOT NULL,
                    INDEX `idx_expires_at` (`expires_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ";
            $this->db->exec($sql);
        }
    }
    
    /**
     * Get cached data
     */
    public function get(string $key) {
        try {
            $stmt = $this->db->prepare("
                SELECT data 
                FROM cache 
                WHERE cache_key = ? AND expires_at > NOW()
                LIMIT 1
            ");
            $stmt->execute([$key]);
            $result = $stmt->fetch();
            
            if ($result) {
                return unserialize($result['data']);
            }
        } catch (\PDOException $e) {
            // Log error if needed
            error_log("Cache get error: " . $e->getMessage());
        }
        
        return null;
    }
    
    /**
     * Set cached data
     */
    public function set(string $key, $data, int $ttl = 300): bool {
        try {
            // Clean old cache first
            $this->clean();
            
            // Insert or update cache
            $stmt = $this->db->prepare("
                INSERT INTO cache (cache_key, data, created_at, expires_at) 
                VALUES (?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND))
                ON DUPLICATE KEY UPDATE 
                    data = VALUES(data),
                    created_at = NOW(),
                    expires_at = VALUES(expires_at)
            ");
            
            return $stmt->execute([$key, serialize($data), $ttl]);
        } catch (\PDOException $e) {
            error_log("Cache set error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Delete cached data
     */
    public function delete(string $key): bool {
        try {
            $stmt = $this->db->prepare("DELETE FROM cache WHERE cache_key = ?");
            return $stmt->execute([$key]);
        } catch (\PDOException $e) {
            error_log("Cache delete error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Delete cache by pattern
     */
    public function deleteByPattern(string $pattern): bool {
        try {
            $stmt = $this->db->prepare("DELETE FROM cache WHERE cache_key LIKE ?");
            return $stmt->execute([$pattern]);
        } catch (\PDOException $e) {
            error_log("Cache delete pattern error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Clean expired cache
     */
    public function clean(): bool {
        try {
            $stmt = $this->db->prepare("DELETE FROM cache WHERE expires_at <= NOW()");
            return $stmt->execute();
        } catch (\PDOException $e) {
            error_log("Cache clean error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Clear all cache
     */
    public function flush(): bool {
        try {
            $stmt = $this->db->prepare("TRUNCATE TABLE cache");
            return $stmt->execute();
        } catch (\PDOException $e) {
            error_log("Cache flush error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get cache statistics
     */
    public function getStats(): array {
        try {
            $stats = [
                'total_entries' => 0,
                'active_entries' => 0,
                'expired_entries' => 0,
                'memory_usage' => 0
            ];
            
            // Total entries
            $stmt = $this->db->query("SELECT COUNT(*) FROM cache");
            $stats['total_entries'] = (int)$stmt->fetchColumn();
            
            // Active entries
            $stmt = $this->db->query("SELECT COUNT(*) FROM cache WHERE expires_at > NOW()");
            $stats['active_entries'] = (int)$stmt->fetchColumn();
            
            // Expired entries
            $stats['expired_entries'] = $stats['total_entries'] - $stats['active_entries'];
            
            // Approximate memory usage (MySQL specific)
            $stmt = $this->db->query("
                SELECT 
                    ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024, 2) as size_mb
                FROM information_schema.TABLES 
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cache'
            ");
            $stats['memory_usage'] = (float)$stmt->fetchColumn();
            
            return $stats;
        } catch (\PDOException $e) {
            error_log("Cache stats error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Check if cache is working
     */
    public function isWorking(): bool {
        try {
            $testKey = '_test_' . uniqid();
            $testData = 'test_' . time();
            
            $this->set($testKey, $testData, 10);
            $retrieved = $this->get($testKey);
            $this->delete($testKey);
            
            return $retrieved === $testData;
        } catch (\Exception $e) {
            return false;
        }
    }
}