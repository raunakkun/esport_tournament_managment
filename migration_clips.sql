-- Run once on your existing database (USE your_db_name; first).
CREATE TABLE IF NOT EXISTS clips (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    game VARCHAR(100) NOT NULL,
    url VARCHAR(500) NOT NULL,            -- YouTube link plays in-site; any other link opens in a new tab
    submitted_by VARCHAR(100) NULL,
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_game (game),
    INDEX idx_featured (is_featured, created_at)
);
