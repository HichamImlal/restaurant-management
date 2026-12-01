<?php

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the initial restaurant, recipe, stock, menu, staff and order schema.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE ingredient (
            id INT AUTO_INCREMENT NOT NULL,
            name VARCHAR(120) NOT NULL,
            base_unit VARCHAR(10) NOT NULL,
            stock_milli BIGINT NOT NULL DEFAULT 0,
            reserved_milli BIGINT NOT NULL DEFAULT 0,
            reorder_threshold_milli BIGINT NOT NULL DEFAULT 0,
            barcode VARCHAR(32) DEFAULT NULL,
            open_food_facts_data JSON DEFAULT NULL,
            open_food_facts_fetched_at DATETIME DEFAULT NULL,
            verified_allergens JSON DEFAULT NULL,
            allergen_review_status VARCHAR(16) NOT NULL,
            allergen_review_source VARCHAR(255) DEFAULT NULL,
            allergen_reviewed_at DATETIME DEFAULT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY(id),
            UNIQUE INDEX UNIQ_INGREDIENT_NAME (name),
            UNIQUE INDEX UNIQ_INGREDIENT_BARCODE (barcode),
            CONSTRAINT CHK_INGREDIENT_STOCK CHECK (stock_milli >= 0),
            CONSTRAINT CHK_INGREDIENT_RESERVED CHECK (reserved_milli >= 0 AND reserved_milli <= stock_milli),
            CONSTRAINT CHK_INGREDIENT_REORDER CHECK (reorder_threshold_milli >= 0)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE supplier (
            id INT AUTO_INCREMENT NOT NULL,
            name VARCHAR(160) NOT NULL,
            email VARCHAR(254) DEFAULT NULL,
            phone VARCHAR(32) DEFAULT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY(id),
            UNIQUE INDEX UNIQ_SUPPLIER_NAME (name)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE purchase (
            id INT AUTO_INCREMENT NOT NULL,
            supplier_id INT NOT NULL,
            supplier_reference VARCHAR(80) DEFAULT NULL,
            created_at DATETIME NOT NULL,
            received_at DATETIME DEFAULT NULL,
            status VARCHAR(16) NOT NULL,
            PRIMARY KEY(id),
            INDEX IDX_PURCHASE_SUPPLIER (supplier_id),
            CONSTRAINT FK_PURCHASE_SUPPLIER FOREIGN KEY (supplier_id) REFERENCES supplier (id) ON DELETE RESTRICT
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE purchase_line (
            id INT AUTO_INCREMENT NOT NULL,
            purchase_id INT NOT NULL,
            ingredient_id INT NOT NULL,
            quantity_milli BIGINT NOT NULL,
            total_cost_cents BIGINT NOT NULL,
            PRIMARY KEY(id),
            INDEX IDX_PURCHASE_LINE_PURCHASE (purchase_id),
            INDEX IDX_PURCHASE_LINE_INGREDIENT (ingredient_id),
            CONSTRAINT FK_PURCHASE_LINE_PURCHASE FOREIGN KEY (purchase_id) REFERENCES purchase (id) ON DELETE CASCADE,
            CONSTRAINT FK_PURCHASE_LINE_INGREDIENT FOREIGN KEY (ingredient_id) REFERENCES ingredient (id) ON DELETE RESTRICT,
            CONSTRAINT CHK_PURCHASE_LINE_QUANTITY CHECK (quantity_milli > 0),
            CONSTRAINT CHK_PURCHASE_LINE_COST CHECK (total_cost_cents >= 0)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE stock_movement (
            id INT AUTO_INCREMENT NOT NULL,
            ingredient_id INT NOT NULL,
            delta_milli BIGINT NOT NULL,
            movement_type VARCHAR(16) NOT NULL,
            reason VARCHAR(255) NOT NULL,
            source_reference VARCHAR(64) DEFAULT NULL,
            moved_at DATETIME NOT NULL,
            PRIMARY KEY(id),
            INDEX IDX_STOCK_MOVEMENT_INGREDIENT_DATE (ingredient_id, moved_at),
            CONSTRAINT FK_STOCK_MOVEMENT_INGREDIENT FOREIGN KEY (ingredient_id) REFERENCES ingredient (id) ON DELETE RESTRICT,
            CONSTRAINT CHK_STOCK_MOVEMENT_DELTA CHECK (delta_milli <> 0)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE recipe (
            id INT AUTO_INCREMENT NOT NULL,
            name VARCHAR(160) NOT NULL,
            yield_milli BIGINT NOT NULL,
            yield_unit VARCHAR(10) NOT NULL,
            PRIMARY KEY(id),
            CONSTRAINT CHK_RECIPE_YIELD CHECK (yield_milli > 0)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE preparation (
            id INT AUTO_INCREMENT NOT NULL,
            recipe_id INT NOT NULL,
            name VARCHAR(160) NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY(id),
            UNIQUE INDEX UNIQ_PREPARATION_RECIPE (recipe_id),
            UNIQUE INDEX UNIQ_PREPARATION_NAME (name),
            CONSTRAINT FK_PREPARATION_RECIPE FOREIGN KEY (recipe_id) REFERENCES recipe (id) ON DELETE RESTRICT
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE dish (
            id INT AUTO_INCREMENT NOT NULL,
            recipe_id INT NOT NULL,
            name VARCHAR(160) NOT NULL,
            description LONGTEXT DEFAULT NULL,
            price_cents BIGINT NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY(id),
            UNIQUE INDEX UNIQ_DISH_RECIPE (recipe_id),
            UNIQUE INDEX UNIQ_DISH_NAME (name),
            CONSTRAINT FK_DISH_RECIPE FOREIGN KEY (recipe_id) REFERENCES recipe (id) ON DELETE RESTRICT,
            CONSTRAINT CHK_DISH_PRICE CHECK (price_cents >= 0)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE recipe_component (
            id INT AUTO_INCREMENT NOT NULL,
            recipe_id INT NOT NULL,
            ingredient_id INT DEFAULT NULL,
            preparation_id INT DEFAULT NULL,
            quantity_milli BIGINT NOT NULL,
            PRIMARY KEY(id),
            INDEX IDX_RECIPE_COMPONENT_RECIPE (recipe_id),
            INDEX IDX_RECIPE_COMPONENT_INGREDIENT (ingredient_id),
            INDEX IDX_RECIPE_COMPONENT_PREPARATION (preparation_id),
            CONSTRAINT FK_RECIPE_COMPONENT_RECIPE FOREIGN KEY (recipe_id) REFERENCES recipe (id) ON DELETE CASCADE,
            CONSTRAINT FK_RECIPE_COMPONENT_INGREDIENT FOREIGN KEY (ingredient_id) REFERENCES ingredient (id) ON DELETE RESTRICT,
            CONSTRAINT FK_RECIPE_COMPONENT_PREPARATION FOREIGN KEY (preparation_id) REFERENCES preparation (id) ON DELETE RESTRICT,
            CONSTRAINT CHK_RECIPE_COMPONENT_TARGET CHECK ((ingredient_id IS NOT NULL AND preparation_id IS NULL) OR (ingredient_id IS NULL AND preparation_id IS NOT NULL)),
            CONSTRAINT CHK_RECIPE_COMPONENT_QUANTITY CHECK (quantity_milli > 0)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE menu (
            id INT AUTO_INCREMENT NOT NULL,
            name VARCHAR(160) NOT NULL,
            price_cents BIGINT NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY(id),
            UNIQUE INDEX UNIQ_MENU_NAME (name),
            CONSTRAINT CHK_MENU_PRICE CHECK (price_cents >= 0)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE menu_section (
            id INT AUTO_INCREMENT NOT NULL,
            menu_id INT NOT NULL,
            name VARCHAR(100) NOT NULL,
            minimum_choices SMALLINT NOT NULL,
            maximum_choices SMALLINT NOT NULL,
            sort_order SMALLINT NOT NULL,
            PRIMARY KEY(id),
            INDEX IDX_MENU_SECTION_MENU (menu_id),
            CONSTRAINT FK_MENU_SECTION_MENU FOREIGN KEY (menu_id) REFERENCES menu (id) ON DELETE CASCADE,
            CONSTRAINT CHK_MENU_SECTION_CHOICES CHECK (minimum_choices >= 0 AND maximum_choices >= minimum_choices AND maximum_choices > 0),
            CONSTRAINT CHK_MENU_SECTION_POSITION CHECK (sort_order >= 0)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE menu_choice (
            id INT AUTO_INCREMENT NOT NULL,
            section_id INT NOT NULL,
            dish_id INT NOT NULL,
            surcharge_cents BIGINT NOT NULL DEFAULT 0,
            PRIMARY KEY(id),
            UNIQUE INDEX UNIQ_MENU_CHOICE_DISH (section_id, dish_id),
            INDEX IDX_MENU_CHOICE_DISH (dish_id),
            CONSTRAINT FK_MENU_CHOICE_SECTION FOREIGN KEY (section_id) REFERENCES menu_section (id) ON DELETE CASCADE,
            CONSTRAINT FK_MENU_CHOICE_DISH FOREIGN KEY (dish_id) REFERENCES dish (id) ON DELETE RESTRICT,
            CONSTRAINT CHK_MENU_CHOICE_SURCHARGE CHECK (surcharge_cents >= 0)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE staff_user (
            id INT AUTO_INCREMENT NOT NULL,
            email VARCHAR(254) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            roles JSON NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY(id),
            UNIQUE INDEX UNIQ_STAFF_USER_EMAIL (email)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE restaurant_order (
            id INT AUTO_INCREMENT NOT NULL,
            created_by_id INT NOT NULL,
            table_number SMALLINT DEFAULT NULL,
            status VARCHAR(16) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY(id),
            INDEX IDX_RESTAURANT_ORDER_CREATED_BY (created_by_id),
            INDEX IDX_RESTAURANT_ORDER_STATUS (status),
            CONSTRAINT FK_RESTAURANT_ORDER_USER FOREIGN KEY (created_by_id) REFERENCES staff_user (id) ON DELETE RESTRICT,
            CONSTRAINT CHK_RESTAURANT_ORDER_TABLE CHECK (table_number IS NULL OR table_number > 0)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE order_line (
            id INT AUTO_INCREMENT NOT NULL,
            order_id INT NOT NULL,
            dish_id INT DEFAULT NULL,
            menu_id INT DEFAULT NULL,
            item_name_snapshot VARCHAR(160) NOT NULL,
            unit_price_cents BIGINT NOT NULL,
            quantity SMALLINT NOT NULL,
            ingredient_cost_snapshot_cents BIGINT DEFAULT NULL,
            status VARCHAR(16) NOT NULL,
            PRIMARY KEY(id),
            INDEX IDX_ORDER_LINE_ORDER (order_id),
            INDEX IDX_ORDER_LINE_DISH (dish_id),
            INDEX IDX_ORDER_LINE_MENU (menu_id),
            CONSTRAINT FK_ORDER_LINE_ORDER FOREIGN KEY (order_id) REFERENCES restaurant_order (id) ON DELETE CASCADE,
            CONSTRAINT FK_ORDER_LINE_DISH FOREIGN KEY (dish_id) REFERENCES dish (id) ON DELETE RESTRICT,
            CONSTRAINT FK_ORDER_LINE_MENU FOREIGN KEY (menu_id) REFERENCES menu (id) ON DELETE RESTRICT,
            CONSTRAINT CHK_ORDER_LINE_PRODUCT CHECK ((dish_id IS NOT NULL AND menu_id IS NULL) OR (dish_id IS NULL AND menu_id IS NOT NULL)),
            CONSTRAINT CHK_ORDER_LINE_PRICE CHECK (unit_price_cents >= 0),
            CONSTRAINT CHK_ORDER_LINE_QUANTITY CHECK (quantity BETWEEN 1 AND 100),
            CONSTRAINT CHK_ORDER_LINE_COST CHECK (ingredient_cost_snapshot_cents IS NULL OR ingredient_cost_snapshot_cents >= 0)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE order_selection (
            id INT AUTO_INCREMENT NOT NULL,
            order_line_id INT NOT NULL,
            choice_id INT NOT NULL,
            dish_name_snapshot VARCHAR(160) NOT NULL,
            surcharge_snapshot_cents BIGINT NOT NULL,
            PRIMARY KEY(id),
            INDEX IDX_ORDER_SELECTION_LINE (order_line_id),
            INDEX IDX_ORDER_SELECTION_CHOICE (choice_id),
            CONSTRAINT FK_ORDER_SELECTION_LINE FOREIGN KEY (order_line_id) REFERENCES order_line (id) ON DELETE CASCADE,
            CONSTRAINT FK_ORDER_SELECTION_CHOICE FOREIGN KEY (choice_id) REFERENCES menu_choice (id) ON DELETE RESTRICT,
            CONSTRAINT CHK_ORDER_SELECTION_SURCHARGE CHECK (surcharge_snapshot_cents >= 0)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");

        $this->addSql("CREATE TABLE stock_reservation (
            id INT AUTO_INCREMENT NOT NULL,
            order_line_id INT NOT NULL,
            ingredient_id INT NOT NULL,
            quantity_milli BIGINT NOT NULL,
            status VARCHAR(16) NOT NULL,
            PRIMARY KEY(id),
            UNIQUE INDEX UNIQ_RESERVATION_LINE_INGREDIENT (order_line_id, ingredient_id),
            INDEX IDX_STOCK_RESERVATION_INGREDIENT (ingredient_id),
            CONSTRAINT FK_STOCK_RESERVATION_LINE FOREIGN KEY (order_line_id) REFERENCES order_line (id) ON DELETE CASCADE,
            CONSTRAINT FK_STOCK_RESERVATION_INGREDIENT FOREIGN KEY (ingredient_id) REFERENCES ingredient (id) ON DELETE RESTRICT,
            CONSTRAINT CHK_STOCK_RESERVATION_QUANTITY CHECK (quantity_milli > 0)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
    }

    public function down(Schema $schema): void
    {
        foreach ([
            'stock_reservation', 'order_selection', 'order_line', 'restaurant_order', 'staff_user', 'menu_choice',
            'menu_section', 'menu', 'recipe_component', 'dish', 'preparation', 'recipe',
            'stock_movement', 'purchase_line', 'purchase', 'supplier', 'ingredient',
        ] as $table) {
            $this->addSql(sprintf('DROP TABLE %s', $table));
        }
    }
}
