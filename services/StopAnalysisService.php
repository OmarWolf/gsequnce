<?php
// src/Services/StopAnalysisService.php
namespace SSD\Services;

use SSD\Repositories\StopRepository;

class StopAnalysisService {
    private $stopRepository;
    
    public function __construct(StopRepository $stopRepository) {
        $this->stopRepository = $stopRepository;
    }
    
    public function getAnalysisData(array $filters): array {
        return [
            'summary' => $this->stopRepository->getSummaryStats($filters),
            'by_cause' => $this->stopRepository->getStopsByCause($filters),
            'by_nature' => $this->stopRepository->getStopsByNature($filters),
            'by_day' => $this->stopRepository->getStopsByDay($filters),
            'by_site' => $this->stopRepository->getStopsBySite($filters),
            'by_machine' => $this->stopRepository->getStopsByMachine($filters),
            'detailed' => $this->stopRepository->getDetailedStops($filters, null, 0, 100)
        ];
    }
    
    public function getPerformanceMetrics(array $filters): array {
        return $this->stopRepository->getPerformanceMetrics($filters);
    }
    
    public function calculateCostImpact(array $filters): array {
        $stops = $this->stopRepository->getDetailedStops($filters, null, 0, 1000);
        $totalHours = array_sum(array_column($stops, 'stop_duration_hours') ?: [0]);
        $avgCostPerHour = 125; // You can make this configurable
        
        return [
            'total' => $totalHours * $avgCostPerHour,
            'per_hour' => $avgCostPerHour
        ];
    }
    
    public function getStopDetails(int $stopId): array {
        return $this->stopRepository->getStopDetails($stopId);
    }
    
    public function resolveStop(int $stopId, string $resolution, int $userId): bool {
        return $this->stopRepository->resolveStop($stopId, $resolution, $userId);
    }
    
    public function getDetailedStops(array $filters, ?string $search, int $offset, int $limit): array {
        return $this->stopRepository->getDetailedStops($filters, $search, $offset, $limit);
    }
}