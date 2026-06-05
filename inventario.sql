CREATE DATABASE IF NOT EXISTS inventario CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish_ci;
USE inventario;

CREATE TABLE IF NOT EXISTS categorias (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    nombre      VARCHAR(100) NOT NULL,
    descripcion TEXT,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS proveedores (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    nombre      VARCHAR(150) NOT NULL,
    contacto    VARCHAR(100),
    telefono    VARCHAR(20),
    email       VARCHAR(100),
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS productos (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    codigo          VARCHAR(50) UNIQUE NOT NULL,
    nombre          VARCHAR(200) NOT NULL,
    descripcion     TEXT,
    categoria_id    INT,
    proveedor_id    INT,
    precio_compra   DECIMAL(10,2) DEFAULT 0.00,
    precio_venta    DECIMAL(10,2) DEFAULT 0.00,
    stock           INT DEFAULT 0,
    stock_minimo    INT DEFAULT 5,
    ubicacion       VARCHAR(100),
    activo          TINYINT(1) DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (categoria_id)  REFERENCES categorias(id)  ON DELETE SET NULL,
    FOREIGN KEY (proveedor_id)  REFERENCES proveedores(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS movimientos (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    producto_id  INT NOT NULL,
    tipo         ENUM('entrada','salida','ajuste') NOT NULL,
    cantidad     INT NOT NULL,
    motivo       VARCHAR(255),
    usuario      VARCHAR(100) DEFAULT 'admin',
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE
);

-- Datos de ejemplo
INSERT IGNORE INTO categorias (nombre, descripcion) VALUES
('Electrónica',    'Componentes y dispositivos electrónicos'),
('Oficina',        'Artículos de papelería y oficina'),
('Herramientas',   'Herramientas manuales y eléctricas'),
('Limpieza',       'Productos de limpieza e higiene');

INSERT IGNORE INTO proveedores (nombre, contacto, telefono, email) VALUES
('TechSupply SAC',    'Carlos Ríos',    '01-234-5678', 'ventas@techsupply.com'),
('OficiMax Perú',     'Ana Torres',     '01-345-6789', 'pedidos@oficmax.pe'),
('HerraTools Lima',   'Pedro Vargas',   '01-456-7890', 'info@herratools.pe');