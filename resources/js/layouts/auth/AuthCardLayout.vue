<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

defineProps<{
    title?: string;
    description?: string;
}>();

const year = new Date().getFullYear();
const appName = usePage().props.name as string;
</script>

<template>
    <div class="auth-page">
        <!-- PANEL DE MARCA -->
        <aside class="auth-brand">
            <div class="auth-brand-flag" aria-hidden="true">
                <span></span><span></span><span></span>
            </div>

            <div class="auth-brand-body">
                <img src="/images/brand/logo-blanco.svg" alt="Perfumes Europeos" class="auth-brand-logo" />

                <h2 class="auth-brand-title">Confía en tu esencia</h2>

                <p class="auth-brand-text">
                    Sistema de ventas, inventario y cierres de caja para las sucursales de Durango.
                </p>

                <ul class="auth-brand-list">
                    <li>Punto de venta con fragancias y envases rellenables</li>
                    <li>Inventario por sucursal y traspasos</li>
                    <li>Cierre del día: efectivo, tarjeta y transferencia</li>
                </ul>
            </div>

            <p class="auth-brand-foot">© {{ year }} {{ appName }}</p>
        </aside>

        <!-- ACCESO -->
        <main class="auth-main">
            <div class="auth-main-inner">
                <div class="auth-logo">
                    <img src="/images/brand/perfumes-europeos.png" alt="Perfumes Europeos" />
                </div>

                <Card class="auth-card">
                    <CardHeader class="auth-card-header">
                        <CardTitle class="auth-card-title">
                            {{ title }}
                        </CardTitle>

                        <CardDescription class="auth-card-description">
                            {{ description }}
                        </CardDescription>
                    </CardHeader>

                    <CardContent class="auth-card-content">
                        <slot />
                    </CardContent>
                </Card>
            </div>
        </main>
    </div>
</template>
