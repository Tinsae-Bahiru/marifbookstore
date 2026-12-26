CREATE DATABASE IF NOT EXISTS maruf_bookstore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE maruf_bookstore;
SET NAMES utf8mb4;
CREATE TABLE users (
 user_id INT AUTO_INCREMENT PRIMARY KEY,
 full_name VARCHAR(120) NOT NULL,
 email VARCHAR(150) NOT NULL UNIQUE,
 phone VARCHAR(30),
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('customer','staff','admin') NOT NULL DEFAULT 'customer',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE categories (
 category_id INT AUTO_INCREMENT PRIMARY KEY,
 category_name VARCHAR(100) NOT NULL UNIQUE,
 description TEXT
) ENGINE=InnoDB;
CREATE TABLE books (
 book_id INT AUTO_INCREMENT PRIMARY KEY,
 category_id INT NOT NULL,
 title VARCHAR(255) NOT NULL,
 author VARCHAR(150) NOT NULL,
 publisher VARCHAR(150),
 description TEXT,
 price DECIMAL(10,2) NOT NULL CHECK (price>=0),
 language VARCHAR(60) NOT NULL,
 quantity_in_stock INT NOT NULL DEFAULT 0 CHECK (quantity_in_stock>=0),
 cover_image VARCHAR(255),
 is_new_arrival TINYINT(1) NOT NULL DEFAULT 0,
 is_bestseller TINYINT(1) NOT NULL DEFAULT 0,
 INDEX idx_books_title(title), INDEX idx_books_author(author), INDEX idx_books_language(language),
 FOREIGN KEY(category_id) REFERENCES categories(category_id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE reviews (
 review_id INT AUTO_INCREMENT PRIMARY KEY,
 book_id INT NOT NULL,
 customer_id INT NOT NULL,
 rating TINYINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
 review_text TEXT NOT NULL,
 review_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(book_id) REFERENCES books(book_id) ON DELETE CASCADE,
 FOREIGN KEY(customer_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE book_requests (
 request_id INT AUTO_INCREMENT PRIMARY KEY,
 customer_id INT NOT NULL,
 requested_title VARCHAR(255) NOT NULL,
 requested_author VARCHAR(150),
 additional_details TEXT,
 request_status ENUM('new','in_progress','fulfilled','closed') NOT NULL DEFAULT 'new',
 submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(customer_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE announcements (
 announcement_id INT AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(200) NOT NULL,
 content TEXT NOT NULL,
 announcement_type ENUM('general','new_arrival','offer','discount') NOT NULL DEFAULT 'general',
 is_published TINYINT(1) NOT NULL DEFAULT 0,
 created_by INT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(created_by) REFERENCES users(user_id)
) ENGINE=InnoDB;
CREATE TABLE book_recommendations (
 recommendation_id INT AUTO_INCREMENT PRIMARY KEY,
 book_id INT NOT NULL,
 recommendation_type ENUM('featured','bestseller','staff_pick') NOT NULL,
 display_order INT NOT NULL DEFAULT 0,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_by INT,
 UNIQUE(book_id,recommendation_type),
 FOREIGN KEY(book_id) REFERENCES books(book_id) ON DELETE CASCADE,
 FOREIGN KEY(created_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE orders (
 order_id INT AUTO_INCREMENT PRIMARY KEY,
 customer_id INT NOT NULL,
 order_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 order_status ENUM('pending','confirmed','completed','cancelled') NOT NULL DEFAULT 'pending',
 total_amount DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK(total_amount>=0),
 customer_note TEXT,
 processed_by INT,
 FOREIGN KEY(customer_id) REFERENCES users(user_id),
 FOREIGN KEY(processed_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE order_items (
 order_item_id INT AUTO_INCREMENT PRIMARY KEY,
 order_id INT NOT NULL,
 book_id INT NOT NULL,
 quantity INT NOT NULL CHECK(quantity>0),
 unit_price DECIMAL(10,2) NOT NULL CHECK(unit_price>=0),
 line_total DECIMAL(10,2) NOT NULL CHECK(line_total>=0),
 FOREIGN KEY(order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
 FOREIGN KEY(book_id) REFERENCES books(book_id)
) ENGINE=InnoDB;
