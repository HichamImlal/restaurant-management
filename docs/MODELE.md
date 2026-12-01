# Data model

The application uses a relational model. Stock quantities are stored as integer thousandths of a canonical unit to avoid floating-point arithmetic. Each ingredient has one base unit: grams, millilitres, or pieces. Recipe entries convert supported input units to that base unit before saving. This model is being implemented in feature-sized steps.

```mermaid
erDiagram
    SUPPLIER ||--o{ PURCHASE : provides
    PURCHASE ||--|{ PURCHASE_LINE : contains
    INGREDIENT ||--o{ PURCHASE_LINE : bought_as
    INGREDIENT ||--o{ STOCK_MOVEMENT : tracked_by
    PREPARATION ||--|| RECIPE : has
    RECIPE ||--|{ RECIPE_COMPONENT : uses
    INGREDIENT ||--o{ RECIPE_COMPONENT : ingredient
    PREPARATION ||--o{ RECIPE_COMPONENT : reusable_component
    DISH ||--|| RECIPE : prepared_from
    RECIPE ||--o{ RECIPE_COMPONENT : nested_recipe
    MENU ||--|{ MENU_SECTION : groups
    MENU_SECTION ||--|{ MENU_CHOICE : offers
    DISH ||--o{ MENU_CHOICE : selectable_dish
    RESTAURANT_ORDER ||--|{ ORDER_LINE : contains
    ORDER_LINE ||--o{ ORDER_SELECTION : selects
    ORDER_LINE ||--o{ STOCK_RESERVATION : reserves
    INGREDIENT ||--o{ STOCK_RESERVATION : reserved_from
    MENU_CHOICE ||--o{ ORDER_SELECTION : chosen_option
    DISH ||--o{ ORDER_LINE : ordered_dish
    MENU ||--o{ ORDER_LINE : ordered_menu
    USER ||--o{ RESTAURANT_ORDER : records
```

## Main records

- **Ingredient:** name, canonical unit, quantity on hand, quantity reserved for active orders, reorder threshold, barcode, Open Food Facts cache, and allergen review status. Available stock is on-hand stock minus active reservations.
- **Recipe / preparation:** reusable composition. A recipe component points to either an ingredient or a nested preparation and stores its quantity in the referenced component's canonical unit.
- **Dish:** sellable dish, recipe, price, and availability state.
- **Menu:** price and sections. Each section defines how many of its listed dishes a guest must choose.
- **Supplier / purchase:** vendor details and itemized incoming stock. Purchases move from draft to received once, and purchase lines preserve the unit price paid at that time.
- **Stock movement:** immutable quantity change with type, timestamp, reason, and optional purchase or order reference. The ingredient balance and movement row are updated in one transaction; count corrections preserve the audit trail.
- **Restaurant order / order line:** lifecycle state, server, dish or menu, quantity, sale price snapshot, and ingredient-cost snapshot when served.
- **Order selection:** the dishes selected for each menu section, so stock use and allergens follow the actual selection.
- **Stock reservation:** ingredients reserved per order line when it is sent to the kitchen. Serving consumes those reservations; cancellation releases them. Ingredient locks and the reservation update run in one transaction.
- **User:** email, password hash, and one or more staff roles (server, kitchen, manager).

## Invariants

- A recipe component references exactly one ingredient or reusable preparation.
- Menu selections satisfy each section's minimum and maximum before the order is sent to the kitchen.
- Stock changes are recorded as movements; a normal order cannot consume more stock than is available.
- Serving an order and recording its consumption happen in one database transaction.
- A served line stores its sale price and ingredient cost so later price changes do not rewrite historical margins.
- Recipes cannot loop through reusable preparations; fractional batch quantities round up to the next stored milli-unit to avoid understating stock needs.
- Missing or conflicting allergen information stays unknown until staff verification is recorded.
