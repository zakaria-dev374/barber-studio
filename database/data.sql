CREATE DATABASE IF NOT EXISTS salon_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE salon_db;

CREATE TABLE IF NOT EXISTS services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    duration_min INT NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    image_path VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS appointments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    client_name VARCHAR(120) NOT NULL,
    client_phone VARCHAR(30) NOT NULL,
    service_id INT NOT NULL,
    appointment_date DATE NOT NULL,
    appointment_time TIME NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'pending',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_appointments_service
        FOREIGN KEY (service_id) REFERENCES services(id)
        ON DELETE RESTRICT
);

INSERT INTO services (name, duration_min, price, image_path) VALUES
('Coupe Homme', 30, 50.00, 'coupe homme.jpg'),
('Taille-Barbe', 20, 30.00, 'images/service-2.jpg'),
('Coupe + Barbe', 45, 75.00, 'image/service-3.jpg'),
('Soin-Visage', 30, 60.00, 'images/service-4.jpg'),
('coupe+protine', 60, 80.00, 'image/service-5.jpg'),
('massage homme', 30, 100.00, 'image/service-6.jpg'),
('coupe+makeup', 30, 35.00, 'coupe homme.jpg'),
('tour-doray', 30, 20.00, 'images/service-4.jpg');
