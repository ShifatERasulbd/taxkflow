export function normalizeRemoteOrderStatus(status) {
    const normalized = String(status ?? '').trim().toLowerCase();

    if (['approved', 'waiting for shipment', 'waiting-for-shipment'].includes(normalized)) {
        return 'waiting for shipment';
    }

    if (['processing', 'ready for shipment', 'ready-for-shipment'].includes(normalized)) {
        return 'ready for shipment';
    }

    if (normalized === 'pending') {
        return 'pending';
    }

    if (normalized === 'shipped') {
        return 'shipped';
    }

    if (normalized === 'delivered') {
        return 'delivered';
    }

    if (['cancelled', 'canceled'].includes(normalized)) {
        return 'cancelled';
    }

    if (normalized === 'refunded') {
        return 'refunded';
    }

    return normalized || 'pending';
}

export function formatRemoteOrderStatus(status) {
    const normalized = normalizeRemoteOrderStatus(status);
    const labels = {
        pending: 'Pending',
        'waiting for shipment': 'Waiting for Shipment',
        'ready for shipment': 'Ready for Shipment',
        shipped: 'Shipped',
        delivered: 'Delivered',
        cancelled: 'Cancelled',
        refunded: 'Refunded',
    };

    return labels[normalized] || normalized.charAt(0).toUpperCase() + normalized.slice(1);
}

const SHIPPING_STATUS_LABELS = {
    created: 'Label created',
    awaiting_collection: 'Awaiting pickup',
    awaiting_drop_off: 'Awaiting drop-off',
    collected: 'Picked up',
};

// Veeqo carrier tracking status (e.g. "in_transit") as shown next to the order status.
export function formatShippingStatus(status) {
    const normalized = String(status ?? '').trim().toLowerCase();

    if (!normalized) {
        return '';
    }

    const words = normalized.replace(/_/g, ' ');

    return SHIPPING_STATUS_LABELS[normalized] || words.charAt(0).toUpperCase() + words.slice(1);
}
