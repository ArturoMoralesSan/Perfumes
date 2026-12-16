<script setup lang="ts">
const name = 'Perfumes Europeos';
</script>

<template>
    <div class="pe-logo">
        <!-- Barra abierta: logo oficial -->
        <img src="/images/brand/perfumes-europeos.png" :alt="name" class="pe-logo-full" />

        <!-- Barra colapsada: monograma con la franja de la bandera -->
        <div class="pe-logo-mark" :title="name">
            PE
            <span class="pe-logo-flag"><i></i><i></i><i></i></span>
        </div>
    </div>
</template>

<style scoped>
.pe-logo {
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: center;
}

.pe-logo-full {
    width: 150px;
    height: auto;
}

.pe-logo-mark {
    position: relative;
    display: none;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    background: var(--ui-ink);
    color: #fff;
    font-family: 'Fjalla One', sans-serif;
    font-size: 14px;
    letter-spacing: 0.02em;
}

.pe-logo-flag {
    position: absolute;
    top: 3px;
    right: -5px;
    display: flex;
    flex-direction: column;
    width: 4px;
    height: 14px;
}

.pe-logo-flag i {
    flex: 1;
}

.pe-logo-flag i:nth-child(1) { background: #182962; }
.pe-logo-flag i:nth-child(2) { background: #fff; }
.pe-logo-flag i:nth-child(3) { background: #f6101e; }

:global([data-collapsible='icon'] .pe-logo-full) {
    display: none;
}

:global([data-collapsible='icon'] .pe-logo-mark) {
    display: flex;
}
</style>
