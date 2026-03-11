<?php
// src/Services/StopAnalysisService.php
namespace SSD\Services;

use SSD\Repositories\StopRepository;

class StopAnalysisService {
    private $stopRepository;
    
    public function __construct(StopRepository $stopRepository) {
        $this->stopRepository = $stopRepository;
    }
    
    /**
     * Get all analysis data in one call
     */
    public function getAnalysisData($filters) {
        return [
            'summary' => $this->stopRepository->getAnalysisSummary($filters),
            'by_cause' => $this->stopRepository->getStopsByCause($filters),
            'by_nature' => $this->stopRepository->getStopsByNature($filters),
            'by_day' => $this->stopRepository->getStopsByDay($filters),
            'by_site' => $this->stopRepository->getStopsBySite($filters),
            'by_machine' => $this->stopRepository->getStopsByMachine($filters),
            'detailed' => $this->stopRepository->getDetailedStops($filters, 'ps.stop_start_datetime DESC', 50, 0)
        ];
    }
    
    /**
     * Get performance metrics
     */
    public function getPerformanceMetrics($filters) {
        return $this->stopRepository->getPerformanceMetrics($filters);
    }
    
    /**
     * Calculate cost impact
     */
    public function calculateCostImpact($filters) {
        return $this->stopRepository->calculateCostImpact($filters);
    }
    
    /**
     * Get single stop details
     */
    public function getStopDetails($stopId) {
        return $this->stopRepository->getStopDetails($stopId);
    }
    
    /**
     * Resolve a stop
     */
    public function resolveStop($stopId, $resolution, $userId) {
        return $this->stopRepository->resolveStop($stopId, $resolution, $userId);
    }
    
    /**
     * Get detailed stops with pagination
     */
    public function getDetailedStops($filters, $sort = null, $limit = 100, $offset = 0) {
        return $this->stopRepository->getDetailedStops($filters, $sort, $limit, $offset);
    }
}