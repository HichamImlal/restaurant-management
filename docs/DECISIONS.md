# Decision log

## 2026-12-01 20:25 UTC — Restaurant domain rules

**Context:** The project brief leaves several rules open. These choices guide the data model and business logic.

**Options considered:** For each question, either use the recommended auditable rule below or use a simpler rule that recalculates history, edits stock directly, treats menus as ordinary dishes, permits negative stock, or assumes missing allergen data is safe.

**Chosen option:**

1. **Historical ingredient costs:** Store the ingredient cost used when an order is fulfilled, so past margins do not change when purchase prices change.
2. **Stock losses:** Store purchases, consumption, losses, and physical-count corrections as dated stock movements with a reason.
3. **Menus:** Model menus as combinations of dishes with defined choices, rather than as ordinary single dishes.
4. **Insufficient stock:** Block order fulfillment when required stock is unavailable. Permit a physical-count correction only through an explicit, recorded adjustment.
5. **Unknown allergens:** Treat missing or conflicting allergen data as unknown until a staff member verifies it. Record the verification source.

**Reasoning:** These rules preserve an audit trail, keep historic margins meaningful, prevent routine overselling, and avoid presenting incomplete allergen data as certain.

**Decided by:** The user.
