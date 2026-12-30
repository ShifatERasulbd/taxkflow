// Shape a remote order into the `remoteOrderSelection` state the Retail POS page expects.
export function buildRetailPosSelection(order) {
    const rawPayload = order?.raw_payload && typeof order.raw_payload === 'object'
        ? order.raw_payload
        : {};

    const normalizedItems = Array.isArray(rawPayload.items)
        ? rawPayload.items
        : (Array.isArray(order?.items) ? order.items : []);

    return {
        id: Number.parseInt(order?.id, 10) || 0,
        remote_id: Number.parseInt(order?.remote_id, 10) || null,
        order_number: String(order?.order_number || '').trim(),
        customer_name: String(order?.customer_name || '').trim(),
        total: Number.parseFloat(order?.total || 0) || 0,
        state_tax: Number.parseFloat(order?.state_tax || 0) || 0,
        stripe_charge: Number.parseFloat(order?.stripe_charge || 0) || 0,
        delivery_cost: Number.parseFloat(order?.delivery_cost || 0) || 0,
        processing_fee: Number.parseFloat(order?.processing_fee || 0) || 0,
        raw_payload: {
            ...rawPayload,
            items: normalizedItems,
        },
    };
}
