-- Run only against a dedicated demonstration database.
CREATE TABLE inventory (
    sku VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    product_name VARCHAR(120) NOT NULL,
    on_hand INT NOT NULL DEFAULT 0,
    CONSTRAINT ck_inventory_quantity CHECK (on_hand BETWEEN 0 AND 1000000000)
) ENGINE=InnoDB;

CREATE TABLE stock_movements (
    sku VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    request_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    delta INT NOT NULL,
    resulting_quantity INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (sku, request_key),
    CONSTRAINT fk_movement_inventory FOREIGN KEY (sku) REFERENCES inventory (sku),
    CONSTRAINT ck_movement_delta CHECK (delta <> 0),
    CONSTRAINT ck_movement_quantity CHECK (resulting_quantity BETWEEN 0 AND 1000000000)
) ENGINE=InnoDB;

INSERT INTO inventory (sku, product_name, on_hand)
VALUES ('DEMO-SWITCH-24', 'Example 24-port network switch', 12);
