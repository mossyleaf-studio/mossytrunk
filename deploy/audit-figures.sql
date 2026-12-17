WITH item AS (
    SELECT i.id, i.product_id, i.variant, i.on_hand, w.name AS workspace, p.reference,
        (SELECT coalesce(sum(l.quantity), 0) FROM stock_lot l WHERE l.item_id = i.id) AS lot_quantity,
        (SELECT coalesce(sum(l.remaining), 0) FROM stock_lot l WHERE l.item_id = i.id) AS lot_remaining,
        EXISTS (
            SELECT 1 FROM stock_check_line c
            WHERE c.product_id = i.product_id AND lower(btrim(c.variant)) IS NOT DISTINCT FROM lower(btrim(i.variant))
        ) AS counted,
        (SELECT coalesce(sum(ol.quantity), 0) FROM order_line ol
            WHERE ol.product_id = i.product_id AND lower(btrim(ol.variant)) IS NOT DISTINCT FROM lower(btrim(i.variant))) AS sold,
        (SELECT coalesce(sum(os.quantity), 0) FROM order_supply os
            WHERE os.product_id = i.product_id AND lower(btrim(os.variant)) IS NOT DISTINCT FROM lower(btrim(i.variant))) AS consumed
    FROM stock_item i
    JOIN workspace w ON w.id = i.workspace_id
    JOIN product p ON p.id = i.product_id
),
sale AS (
    SELECT o.id, o.reference, w.name AS workspace, o.shipping_cents, o.postage_cents,
        o.subtotal_cents, o.discount_total_cents, o.total_cents, o.cost_of_goods_cents, o.supplies_cost_cents, o.channel_costs_cents,
        (SELECT coalesce(sum(ol.quantity * ol.unit_price_cents), 0) FROM order_line ol WHERE ol.order_id = o.id) AS lines_total,
        (SELECT coalesce(sum(ol.discount_cents), 0) FROM order_line ol WHERE ol.order_id = o.id) AS line_shares,
        (SELECT coalesce(sum(coalesce(ol.cost_cents, 0)), 0) FROM order_line ol WHERE ol.order_id = o.id) AS line_costs,
        (SELECT coalesce(sum(os.cost_cents), 0) FROM order_supply os WHERE os.order_id = o.id) AS supply_costs,
        (SELECT coalesce(sum((d ->> 'amount')::bigint), 0) FROM jsonb_array_elements(o.applied_discounts) d) AS discounts,
        (SELECT coalesce(sum((c ->> 'amount')::bigint), 0) FROM json_array_elements(o.channel_charges) c) AS charges
    FROM "order" o
    JOIN workspace w ON w.id = o.workspace_id
),
figure AS (
    SELECT *, lines_total AS expected_subtotal, lines_total - discounts + shipping_cents AS expected_total,
        charges + postage_cents AS expected_channel_costs
    FROM sale
)
SELECT promise, workspace, reference, variant, recorded, expected FROM (
    SELECT 'stock lot' AS promise, w.name AS workspace, p.reference, coalesce(i.variant, '') AS variant,
        l.remaining || '/' || l.quantity AS recorded, '0..' || l.quantity AS expected
    FROM stock_lot l
    JOIN stock_item i ON i.id = l.item_id
    JOIN workspace w ON w.id = i.workspace_id
    JOIN product p ON p.id = i.product_id
    WHERE l.quantity < 1 OR l.remaining < 0 OR l.remaining > l.quantity
    UNION ALL
    SELECT 'stock lots', workspace, reference, coalesce(variant, ''), lot_remaining::text, greatest(on_hand, 0)::text
    FROM item WHERE lot_remaining <> greatest(on_hand, 0)
    UNION ALL
    SELECT 'stock in-out', workspace, reference, coalesce(variant, ''), on_hand::text, (lot_quantity - sold - consumed)::text
    FROM item WHERE NOT counted AND on_hand <> lot_quantity - sold - consumed
    UNION ALL
    SELECT 'order subtotal', workspace, reference, '', subtotal_cents::text, expected_subtotal::text
    FROM figure WHERE subtotal_cents <> expected_subtotal
    UNION ALL
    SELECT 'order discounts', workspace, reference, '', discount_total_cents::text, discounts::text
    FROM figure WHERE discount_total_cents <> discounts
    UNION ALL
    SELECT 'order total', workspace, reference, '', total_cents::text, expected_total::text
    FROM figure WHERE total_cents <> expected_total
    UNION ALL
    SELECT 'order line shares', workspace, reference, '', line_shares::text, discounts::text
    FROM figure WHERE line_shares <> discounts
    UNION ALL
    SELECT 'order cost of goods', workspace, reference, '', cost_of_goods_cents::text, line_costs::text
    FROM figure WHERE cost_of_goods_cents <> line_costs
    UNION ALL
    SELECT 'order supplies cost', workspace, reference, '', supplies_cost_cents::text, supply_costs::text
    FROM figure WHERE supplies_cost_cents <> supply_costs
    UNION ALL
    SELECT 'order channel costs', workspace, reference, '', channel_costs_cents::text, expected_channel_costs::text
    FROM figure WHERE channel_costs_cents <> expected_channel_costs
) broken
ORDER BY promise, workspace, reference, variant;
