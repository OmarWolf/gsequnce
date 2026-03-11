<?php
namespace SSD\System;

use SSD\Config\Database;

class Monitoring {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }
    
    public function getSystemStats() {
        try {
            $stats = [];
            
            // Get counts
            $queries = [
                'users' => "SELECT COUNT(*) as count FROM users WHERE is_active = TRUE",
                'sequences' => "SELECT COUNT(*) as count FROM production_sequences",
                'active_sequences' => "SELECT COUNT(*) as count FROM production_sequences WHERE encours_fabrication = 1",
                'pending_approvals' => "SELECT COUNT(*) as count FROM approval_requests WHERE status IN ('PENDING', 'IN_REVIEW')",
                'clients' => "SELECT COUNT(*) as count FROM clients WHERE status = 'ACTIVE'",
                'sites' => "SELECT COUNT(*) as count FROM sites WHERE is_active = TRUE"
            ];
            
            foreach ($queries as $key => $query) {
                $stmt = $this->db->query($query);
                $stats[$key] = $stmt->fetch()['count'];
            }
            
            // Get recent activities
            $stmt = $this->db->query("
                SELECT action_type, entity_type, COUNT(*) as count, DATE(created_at) as date
                FROM audit_logs 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                GROUP BY DATE(created_at), action_type, entity_type
                ORDER BY date DESC
                LIMIT 20
            ");
            $stats['recent_activities'] = $stmt->fetchAll();
            
            // Get system health
            $stmt = $this->db->query("SHOW GLOBAL STATUS LIKE 'Threads_connected'");
            $stats['db_connections'] = $stmt->fetch()['Value'];
            
            $stmt = $this->db->query("SHOW PROCESSLIST");
            $stats['db_processes'] = $stmt->rowCount();
            
            // Get disk space (simulated - in production use disk_free_space())
            $stats['disk_usage'] = [
                'total' => disk_total_space(__DIR__),
                'free' => disk_free_space(__DIR__),
                'used_percent' => round((1 - disk_free_space(__DIR__) / disk_total_space(__DIR__)) * 100, 2)
            ];
            
            // Get memory usage
            $stats['memory_usage'] = [
                'usage' => memory_get_usage(true),
                'peak' => memory_get_peak_usage(true),
                'limit' => ini_get('memory_limit')
            ];
            
            return $stats;
            
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }
    
    public function checkDatabaseHealth() {
        try {
            $health = [];
            
            // Check database connection
            $stmt = $this->db->query("SELECT 1");
            $health['connection'] = $stmt->fetch() ? 'OK' : 'ERROR';
            
            // Check tables
            $stmt = $this->db->query("SHOW TABLES");
            $tables = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            $health['tables_count'] = count($tables);
            
            // Check for missing tables
            $requiredTables = ['users', 'production_sequences', 'roles', 'permissions', 'sites', 'clients'];
            $missingTables = array_diff($requiredTables, $tables);
            $health['missing_tables'] = $missingTables;
            
            // Check table sizes
            $tableSizes = [];
            foreach ($tables as $table) {
                $stmt = $this->db->query("SELECT COUNT(*) as count FROM $table");
                $tableSizes[$table] = $stmt->fetch()['count'];
            }
            $health['table_sizes'] = $tableSizes;
            
            // Check foreign key constraints
            $stmt = $this->db->query("
                SELECT 
                    TABLE_NAME,
                    COLUMN_NAME,
                    CONSTRAINT_NAME,
                    REFERENCED_TABLE_NAME,
                    REFERENCED_COLUMN_NAME
                FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ");
            $health['foreign_keys'] = $stmt->fetchAll();
            
            // Check for orphaned records
            $orphans = [];
            
            // Check sequences without site
            $stmt = $this->db->query("
                SELECT ps.sequence_id, ps.sequence_num
                FROM production_sequences ps
                LEFT JOIN sites s ON ps.site_id = s.site_id
                WHERE s.site_id IS NULL
            ");
            $orphans['sequences_without_site'] = $stmt->fetchAll();
            
            // Check users without role
            $stmt = $this->db->query("
                SELECT u.id, u.username
                FROM users u
                LEFT JOIN user_roles ur ON u.id = ur.user_id
                WHERE ur.user_id IS NULL
                AND u.is_active = TRUE
            ");
            $orphans['users_without_role'] = $stmt->fetchAll();
            
            $health['orphans'] = $orphans;
            
            return $health;
            
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }
    
    public function getPerformanceMetrics() {
        try {
            $metrics = [];
            
            // Query performance
            $stmt = $this->db->query("
                SELECT 
                    AVG_QUERY_TIME,
                    COUNT_QUERIES
                FROM (
                    SELECT 
                        AVG(TIME_TO_SEC(TIMEDIFF(END_TIME, START_TIME))) as AVG_QUERY_TIME,
                        COUNT(*) as COUNT_QUERIES
                    FROM mysql.slow_log 
                    WHERE start_time >= DATE_SUB(NOW(), INTERVAL 1 DAY)
                ) as slow_log_summary
            ");
            $slowLog = $stmt->fetch();
            $metrics['slow_queries'] = $slowLog ?: ['AVG_QUERY_TIME' => 0, 'COUNT_QUERIES' => 0];
            
            // Get active sessions
            $stmt = $this->db->query("SHOW PROCESSLIST");
            $processes = $stmt->fetchAll();
            
            $activeSessions = array_filter($processes, function($process) {
                return $process['Command'] !== 'Sleep';
            });
            
            $metrics['active_sessions'] = count($activeSessions);
            $metrics['total_sessions'] = count($processes);
            
            // Get query cache status
            $stmt = $this->db->query("SHOW STATUS LIKE 'Qcache%'");
            $queryCache = [];
            while ($row = $stmt->fetch()) {
                $queryCache[$row['Variable_name']] = $row['Value'];
            }
            $metrics['query_cache'] = $queryCache;
            
            // Get table cache hit rate
            $stmt = $this->db->query("SHOW STATUS LIKE 'Table_open_cache%'");
            $tableCache = [];
            while ($row = $stmt->fetch()) {
                $tableCache[$row['Variable_name']] = $row['Value'];
            }
            $metrics['table_cache'] = $tableCache;
            
            return $metrics;
            
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }
    
    public function generateReport() {
        $report = [
            'timestamp' => date('Y-m-d H:i:s'),
            'system_stats' => $this->getSystemStats(),
            'database_health' => $this->checkDatabaseHealth(),
            'performance_metrics' => $this->getPerformanceMetrics(),
            'server_info' => [
                'php_version' => PHP_VERSION,
                'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'N/A',
                'database_version' => $this->db->getAttribute(\PDO::ATTR_SERVER_VERSION),
                'web_server' => php_sapi_name()
            ]
        ];
        
        return $report;
    }
    
    public function sendAlerts($thresholds = []) {
        $defaultThresholds = [
            'disk_usage_percent' => 90,
            'memory_usage_percent' => 80,
            'db_connections' => 100,
            'pending_approvals' => 20
        ];
        
        $thresholds = array_merge($defaultThresholds, $thresholds);
        $alerts = [];
        
        $stats = $this->getSystemStats();
        
        // Check disk usage
        if ($stats['disk_usage']['used_percent'] > $thresholds['disk_usage_percent']) {
            $alerts[] = [
                'level' => 'CRITICAL',
                'message' => "High disk usage: {$stats['disk_usage']['used_percent']}% used",
                'metric' => 'disk_usage'
            ];
        }
        
        // Check memory usage
        $memoryPercent = ($stats['memory_usage']['usage'] / $this->parseMemoryLimit($stats['memory_usage']['limit'])) * 100;
        if ($memoryPercent > $thresholds['memory_usage_percent']) {
            $alerts[] = [
                'level' => 'WARNING',
                'message' => "High memory usage: " . round($memoryPercent, 2) . "%",
                'metric' => 'memory_usage'
            ];
        }
        
        // Check database connections
        if ($stats['db_connections'] > $thresholds['db_connections']) {
            $alerts[] = [
                'level' => 'WARNING',
                'message' => "High database connections: {$stats['db_connections']}",
                'metric' => 'db_connections'
            ];
        }
        
        // Check pending approvals
        if ($stats['pending_approvals'] > $thresholds['pending_approvals']) {
            $alerts[] = [
                'level' => 'INFO',
                'message' => "High pending approvals: {$stats['pending_approvals']}",
                'metric' => 'pending_approvals'
            ];
        }
        
        // Check for orphaned records
        if (!empty($stats['database_health']['orphans'])) {
            foreach ($stats['database_health']['orphans'] as $type => $orphans) {
                if (!empty($orphans)) {
                    $alerts[] = [
                        'level' => 'WARNING',
                        'message' => "Found " . count($orphans) . " orphaned records in $type",
                        'metric' => 'data_integrity'
                    ];
                }
            }
        }
        
        return $alerts;
    }
    
    private function parseMemoryLimit($limit) {
        $value = (int) $limit;
        $unit = strtoupper(substr($limit, -1));
        
        switch ($unit) {
            case 'G': return $value * 1024 * 1024 * 1024;
            case 'M': return $value * 1024 * 1024;
            case 'K': return $value * 1024;
            default: return $value;
        }
    }
}