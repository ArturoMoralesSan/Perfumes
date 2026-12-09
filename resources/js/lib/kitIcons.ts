/**
 * Íconos disponibles para inclusiones y kit de recuperación.
 * Debe coincidir con App\Support\KitIcons (validación del servidor).
 */
import {
    Apple,
    Award,
    Backpack,
    Banana,
    Candy,
    Cherry,
    Citrus,
    Coffee,
    Cookie,
    Droplets,
    Flag,
    Footprints,
    Gift,
    GlassWater,
    Grape,
    Heart,
    Medal,
    Milk,
    Package,
    Sandwich,
    Shirt,
    ShoppingBag,
    Sparkles,
    Ticket,
    Timer,
    Trophy,
    Zap,
} from 'lucide-vue-next';
import type { Component } from 'vue';

export const KIT_ICONS: { name: string; label: string; component: Component }[] = [
    { name: 'Shirt', label: 'Playera', component: Shirt },
    { name: 'Ticket', label: 'Número / boleto', component: Ticket },
    { name: 'Medal', label: 'Medalla', component: Medal },
    { name: 'Award', label: 'Reconocimiento', component: Award },
    { name: 'Trophy', label: 'Trofeo', component: Trophy },
    { name: 'Gift', label: 'Regalo', component: Gift },
    { name: 'Backpack', label: 'Mochila / chaleco', component: Backpack },
    { name: 'Package', label: 'Paquete', component: Package },
    { name: 'ShoppingBag', label: 'Bolsa', component: ShoppingBag },
    { name: 'Timer', label: 'Cronometraje', component: Timer },
    { name: 'Footprints', label: 'Corredor', component: Footprints },
    { name: 'Flag', label: 'Bandera / meta', component: Flag },
    { name: 'Zap', label: 'Energía / gel', component: Zap },
    { name: 'Heart', label: 'Corazón', component: Heart },
    { name: 'Sparkles', label: 'Sorpresa', component: Sparkles },
    { name: 'GlassWater', label: 'Agua', component: GlassWater },
    { name: 'Droplets', label: 'Hidratación', component: Droplets },
    { name: 'Milk', label: 'Bebida', component: Milk },
    { name: 'Banana', label: 'Plátano', component: Banana },
    { name: 'Apple', label: 'Manzana', component: Apple },
    { name: 'Cherry', label: 'Fruta', component: Cherry },
    { name: 'Citrus', label: 'Naranja', component: Citrus },
    { name: 'Grape', label: 'Uvas', component: Grape },
    { name: 'Cookie', label: 'Barrita / galleta', component: Cookie },
    { name: 'Candy', label: 'Dulce', component: Candy },
    { name: 'Sandwich', label: 'Sándwich', component: Sandwich },
    { name: 'Coffee', label: 'Café', component: Coffee },
];

/** Componente del ícono (o null si no hay / no existe). */
export const kitIcon = (name: string | null | undefined): Component | null =>
    KIT_ICONS.find((icon) => icon.name === name)?.component ?? null;

/** Campos de ícono/foto que comparten inclusiones y kit de recuperación. */
export interface KitVisual {
    icon: string;
    /** Ruta guardada en storage. */
    image: string | null;
    /** Foto nueva a subir. */
    image_file: File | null;
    remove_image: boolean;
}

/*
|--------------------------------------------------------------------------
| Kit de recuperación (formulario del admin)
|--------------------------------------------------------------------------
*/

export interface RecoveryItemForm extends KitVisual {
    id: number | null;
    name: string;
    description: string;
    show_on_home: boolean;
}

export const createRecoveryItem = (): RecoveryItemForm => ({
    id: null,
    name: '',
    description: '',
    icon: '',
    image: null,
    image_file: null,
    remove_image: false,
    show_on_home: true,
});

/** Elementos guardados → formulario. */
export const toRecoveryForm = (
    items: {
        id: number;
        name: string;
        description: string | null;
        icon: string | null;
        image: string | null;
        show_on_home: boolean;
    }[] = [],
): RecoveryItemForm[] =>
    items.map((item) => ({
        id: item.id,
        name: item.name,
        description: item.description ?? '',
        icon: item.icon ?? '',
        image: item.image,
        image_file: null,
        remove_image: false,
        show_on_home: !!item.show_on_home,
    }));

/** Campos nuevos de una inclusión (ícono/foto y destacado). */
export const inclusionVisualDefaults = (inclusion?: {
    icon?: string | null;
    image?: string | null;
    show_on_home?: boolean;
}) => ({
    icon: inclusion?.icon ?? '',
    image: inclusion?.image ?? null,
    image_file: null as File | null,
    remove_image: false,
    show_on_home: !!inclusion?.show_on_home,
});
