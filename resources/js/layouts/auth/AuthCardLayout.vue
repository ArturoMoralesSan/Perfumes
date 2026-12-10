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

            <!-- Ilustración "Porque Europa está cerca de ti" (banner de sucursales) -->
            <img
                src="/images/brand/login-europa.webp"
                alt=""
                class="auth-brand-art"
                aria-hidden="true"
            />

            <div class="auth-brand-body">
                <img
                    src="/images/brand/logo-blanco.svg"
                    alt="Perfumes Europeos"
                    class="auth-brand-logo"
                />

                <h2 class="auth-brand-title">Porque Europa está cerca de ti</h2>

                <p class="auth-brand-text">
                    Ventas e inventario de tus sucursales.
                </p>
            </div>

            <p class="auth-brand-foot">© {{ year }} {{ appName }}</p>
        </aside>

        <!-- ACCESO -->
        <main class="auth-main">
            <div class="auth-main-inner">
                <div class="auth-logo">
                    <img
                        src="/images/brand/perfumes-europeos.png"
                        alt="Perfumes Europeos"
                    />
                </div>

                <Card class="auth-card">
                    <CardHeader class="auth-card-header">
                        <span class="auth-card-eyebrow">Bienvenido</span>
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
