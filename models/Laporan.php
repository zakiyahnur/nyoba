<?php
class Laporan {
    private $conn;
    private $table = 'laporan';

    public $id;
    public $user_id;
    public $kategori_id;
    public $title;
    public $description;
    public $location_address;
    public $latitude;
    public $longitude;
    public $status;
    public $created_at;

    public function __construct($db) {
        $this->conn = $db;
    }

    // Create report
    public function create() {
        $query = "INSERT INTO {$this->table} 
                  (user_id, kategori_id, title, description, location_address, latitude, longitude, status) 
                  VALUES (:user_id, :kategori_id, :title, :description, :location_address, :latitude, :longitude, :status)";
        
        $stmt = $this->conn->prepare($query);
        
        $stmt->bindParam(':user_id', $this->user_id);
        $stmt->bindParam(':kategori_id', $this->kategori_id);
        $stmt->bindParam(':title', $this->title);
        $stmt->bindParam(':description', $this->description);
        $stmt->bindParam(':location_address', $this->location_address);
        $stmt->bindParam(':latitude', $this->latitude);
        $stmt->bindParam(':longitude', $this->longitude);
        $stmt->bindParam(':status', $this->status);
        
        return $stmt->execute();
    }

    // Get all reports (for admin)
    public function getAll() {
        $query = "SELECT l.*, u.name as user_name, k.name as kategori_name 
                  FROM {$this->table} l
                  LEFT JOIN users u ON l.user_id = u.id
                  LEFT JOIN kategori k ON l.kategori_id = k.id
                  ORDER BY l.created_at DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // Get reports by user
    public function getByUser($user_id) {
        $query = "SELECT l.*, k.name as kategori_name 
                  FROM {$this->table} l
                  LEFT JOIN kategori k ON l.kategori_id = k.id
                  WHERE l.user_id = ?
                  ORDER BY l.created_at DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$user_id]);
        return $stmt->fetchAll();
    }

    // Get report by ID
    public function getById($id) {
        $query = "SELECT l.*, u.name as user_name, k.name as kategori_name 
                  FROM {$this->table} l
                  LEFT JOIN users u ON l.user_id = u.id
                  LEFT JOIN kategori k ON l.kategori_id = k.id
                  WHERE l.id = ?";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    // Update report
    public function update() {
        $query = "UPDATE {$this->table} 
                  SET kategori_id = :kategori_id, 
                      title = :title, 
                      description = :description, 
                      location_address = :location_address,
                      latitude = :latitude,
                      longitude = :longitude,
                      status = :status
                  WHERE id = :id";
        
        $stmt = $this->conn->prepare($query);
        
        $stmt->bindParam(':kategori_id', $this->kategori_id);
        $stmt->bindParam(':title', $this->title);
        $stmt->bindParam(':description', $this->description);
        $stmt->bindParam(':location_address', $this->location_address);
        $stmt->bindParam(':latitude', $this->latitude);
        $stmt->bindParam(':longitude', $this->longitude);
        $stmt->bindParam(':status', $this->status);
        $stmt->bindParam(':id', $this->id);
        
        return $stmt->execute();
    }

    // Delete report
    public function delete() {
        $query = "DELETE FROM {$this->table} WHERE id = ?";
        $stmt = $this->conn->prepare($query);
        return $stmt->execute([$this->id]);
    }

    // Get stats for dashboard
    public function getStats() {
        $stats = [];
        
        // Total reports
        $query = "SELECT COUNT(*) as total FROM {$this->table}";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['total'] = $stmt->fetch()['total'];
        
        // By status
        $query = "SELECT status, COUNT(*) as count FROM {$this->table} GROUP BY status";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['by_status'] = $stmt->fetchAll();
        
        // Recent reports
        $query = "SELECT * FROM {$this->table} ORDER BY created_at DESC LIMIT 5";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['recent'] = $stmt->fetchAll();
        
        return $stats;
    }

    // Get reports by month for chart
    public function getByMonth() {
        $query = "SELECT 
                    DATE_FORMAT(created_at, '%Y-%m') as month,
                    COUNT(*) as count
                  FROM {$this->table}
                  GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                  ORDER BY month DESC
                  LIMIT 6";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
?>