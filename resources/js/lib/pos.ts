import type { VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';

const currency = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});

export const money = (value: number | string | null | undefined): string =>
    currency.format(Number(value ?? 0));

export const num = (value: number | string | null | undefined): string =>
    new Intl.NumberFormat('es-MX').format(Number(value ?? 0));

export const dateTime = (value: string | null | undefined): string =>
    value
        ? new Date(value).toLocaleString('es-MX', {
              dateStyle: 'short',
              timeStyle: 'short',
          })
        : '—';

export const dateOnly = (value: string | null | undefined): string => {
    if (!value) {
        return '—';
    }

    const [y, m, d] = value.substring(0, 10).split('-').map(Number);

    return new Date(y, m - 1, d).toLocaleDateString('es-MX', {
        weekday: 'short',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
};

/** Fecha local en formato YYYY-MM-DD (el de los campos de fecha). */
export const isoDate = (d: Date = new Date()): string =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

/** Corrige un rango: el inicio no puede ser futuro ni el fin anterior al inicio. */
export const fixRange = (f: { from?: string | null; to?: string | null }): void => {
    const today = isoDate();

    if (f.from && f.from > today) {
        f.from = today;
    }

    if (f.from && f.to && f.to < f.from) {
        f.to = f.from;
    }
};

/** Navega con filtros (elimina vacíos). */
export const applyFilters = (
    url: string,
    filters: Record<string, unknown>,
    options: Omit<VisitOptions, 'method' | 'data'> = {},
): void => {
    const query: Record<string, string> = {};

    Object.entries(filters).forEach(([key, value]) => {
        if (value !== null && value !== undefined && value !== '') {
            query[key] = String(value);
        }
    });

    router.get(url, query, { preserveState: true, preserveScroll: true, replace: true, ...options });
};

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface Paginated<T> {
    data: T[];
    links: PaginationLink[];
    total: number;
    from: number | null;
    to: number | null;
    current_page: number;
    last_page: number;
}

export const saleStatusBadge = (status: string): string =>
    ({
        completed: 'badge-green',
        paid: 'badge-green',
        cancelled: 'badge-red',
        pending: 'badge-amber',
    })[status] ?? '';

export const requestStatus: Record<string, { label: string; badge: string }> = {
    pending: { label: 'Pendiente', badge: 'badge-amber' },
    approved: { label: 'Aprobada', badge: 'badge-green' },
    rejected: { label: 'Rechazada', badge: 'badge-red' },
    cancelled: { label: 'Cancelada', badge: '' },
};
