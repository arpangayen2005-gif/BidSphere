CREATE TABLE IF NOT EXISTS users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(70) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('member','admin') NOT NULL DEFAULT 'member'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lots (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 seller INT UNSIGNED NOT NULL,
 title VARCHAR(90) NOT NULL,
 category VARCHAR(40) NOT NULL,
 details TEXT NOT NULL,
 item_condition VARCHAR(40) NOT NULL,
 photo VARCHAR(40) NOT NULL,
 image_data MEDIUMBLOB,
 opening INT NOT NULL,
 increment_by INT NOT NULL,
 deposit INT NOT NULL,
 duration INT NOT NULL,
 state ENUM('review','live','rejected','closed','cancelled') NOT NULL DEFAULT 'review',
 price INT NOT NULL,
 leader INT UNSIGNED,
 ends_at BIGINT NOT NULL DEFAULT 0,
 extensions TINYINT UNSIGNED NOT NULL DEFAULT 0,
 bid_count INT NOT NULL DEFAULT 0,
 featured TINYINT NOT NULL DEFAULT 0,
 FOREIGN KEY (seller) REFERENCES users(id),
 FOREIGN KEY (leader) REFERENCES users(id),
 INDEX(state,ends_at)
) ENGINE=InnoDB;

-- One private instruction per submission. Never expose the ceiling in the public feed.
CREATE TABLE IF NOT EXISTS offers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 lot_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 ceiling INT NOT NULL,
 automatic TINYINT NOT NULL,
 created BIGINT NOT NULL,
 FOREIGN KEY (lot_id) REFERENCES lots(id),
 FOREIGN KEY (user_id) REFERENCES users(id),
 INDEX(lot_id,user_id,id), INDEX(user_id,created)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bids (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 lot_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 amount INT NOT NULL,
 automatic TINYINT NOT NULL,
 created BIGINT NOT NULL,
 FOREIGN KEY (lot_id) REFERENCES lots(id),
 FOREIGN KEY (user_id) REFERENCES users(id),
 INDEX(lot_id,id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS watches (
 user_id INT UNSIGNED NOT NULL,
 lot_id INT UNSIGNED NOT NULL,
 PRIMARY KEY(user_id,lot_id),
 FOREIGN KEY (user_id) REFERENCES users(id),
 FOREIGN KEY (lot_id) REFERENCES lots(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notices (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 lot_id INT UNSIGNED NOT NULL,
 body VARCHAR(255) NOT NULL,
 created BIGINT NOT NULL,
 seen TINYINT NOT NULL DEFAULT 0,
 FOREIGN KEY (user_id) REFERENCES users(id),
 FOREIGN KEY (lot_id) REFERENCES lots(id),
 INDEX(user_id,seen)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS flags (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 lot_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 reason VARCHAR(180) NOT NULL,
 created BIGINT NOT NULL,
 reviewed TINYINT NOT NULL DEFAULT 0,
 FOREIGN KEY (user_id) REFERENCES users(id),
 FOREIGN KEY (lot_id) REFERENCES lots(id)
) ENGINE=InnoDB;

-- Amounts everywhere, including the ledger, are integer paise.
CREATE TABLE IF NOT EXISTS payments (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 lot_id INT UNSIGNED NOT NULL,
 purpose ENUM('deposit','purchase') NOT NULL,
 amount INT NOT NULL,
 gateway ENUM('demo','razorpay_test') NOT NULL,
 receipt VARCHAR(40) NOT NULL UNIQUE,
 order_ref VARCHAR(80) UNIQUE,
 payment_ref VARCHAR(80) UNIQUE,
 refund_ref VARCHAR(80) UNIQUE,
 status ENUM('created','paid','refunding','refunded','refund_failed') NOT NULL DEFAULT 'created',
 created BIGINT NOT NULL,
 paid_at BIGINT,
 UNIQUE(user_id,lot_id,purpose),
 FOREIGN KEY (user_id) REFERENCES users(id),
 FOREIGN KEY (lot_id) REFERENCES lots(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS webhook_events (
 event_id VARCHAR(160) PRIMARY KEY,
 event_type VARCHAR(80) NOT NULL,
 received BIGINT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS changes (
 id TINYINT PRIMARY KEY,
 revision BIGINT NOT NULL DEFAULT 0
) ENGINE=InnoDB;
INSERT IGNORE INTO changes (id) VALUES (1);
