<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

import {
    BadgeCheck,
    BookOpen,
    BriefcaseBusiness,
    Building2,
    CalendarDays,
    CircleUserRound,
    CreditCard,
    Handshake,
    Image,
    Images,
    KeyRound,
    LayoutDashboard,
    LayoutGrid,
    MapPin,
    Package,
    Receipt,
    Route,
    Settings,
    Shield,
    ShoppingBag,
    ShoppingCart,
    Store,
    Tag,
    Ticket,
    Trophy,
    Users,
    UsersRound,
    ArrowLeftRight,
    Ban,
    Boxes,
    Calculator,
    ChartColumn,
    History,
    PackagePlus,
    ScanBarcode,
    SprayCan,
    Droplets,
    FlaskConical,
    Smartphone,
    FilePlus,
    Scale,
    Wallet,
    Map as MapIcon,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed } from 'vue';

import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';

import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';

import admin from '@/routes/admin';
import type { NavItem } from '@/types';

interface MenuLink {
    id: number;
    menu_id: number;
    name: string;
    icon: string | null;
    order: number;
    route: string | null;
    url: string;
    permission_id: number | null;
}

interface Menu {
    id: number;
    icon: string | null;
    name: string;
    order: number;
    route: string | null;
    url: string | null;
    is_submenu: boolean;
    links: MenuLink[];
}

const page = usePage();

const menus = page.props.menus as Menu[];

/** Íconos que puede usar el menú (columna `icon` de menus y links). */
const icons: Record<string, LucideIcon> = {
    BadgeCheck,
    BookOpen,
    BriefcaseBusiness,
    Building2,
    CalendarDays,
    CircleUserRound,
    CreditCard,
    Handshake,
    Image,
    Images,
    KeyRound,
    LayoutDashboard,
    LayoutGrid,
    Map: MapIcon,
    MapPin,
    Package,
    Receipt,
    Route,
    Settings,
    Shield,
    ShoppingBag,
    ShoppingCart,
    Store,
    Tag,
    Ticket,
    Trophy,
    Users,
    UsersRound,
    ArrowLeftRight,
    Ban,
    Boxes,
    Calculator,
    ChartColumn,
    History,
    PackagePlus,
    ScanBarcode,
    SprayCan,
    Droplets,
    FlaskConical,
    Smartphone,
    FilePlus,
    Scale,
    Wallet,
};

function getIcon(icon: string | null) {
    if (!icon) {
        return LayoutGrid;
    }

    return icons[icon] ?? LayoutGrid;
}

const mainNavItems: NavItem[] = menus.map((menu) => {
    if (menu.is_submenu) {
        return {
            title: menu.name,
            icon: getIcon(menu.icon),

            children: menu.links.map((link) => ({
                title: link.name,
                href: link.url,
                icon: link.icon
                    ? getIcon(link.icon)
                    : undefined,
            })),
        };
    }

    return {
        title: menu.name,
        href: menu.url ?? '#',
        icon: getIcon(menu.icon),
    };
});

const footerNavItems: NavItem[] = [];

/** Sucursal en la que trabaja el usuario (o todas, para quien las ve todas). */
const branchLabel = computed(() => {
    const auth = page.props.auth as { branch?: { name: string } | null; allBranches?: boolean };

    if (auth?.branch?.name) {
        return { name: auth.branch.name, all: false };
    }

    return auth?.allBranches ? { name: 'Todas las sucursales', all: true } : null;
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        size="lg"
                        as-child
                    >
                        <Link :href="admin.dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>

            <div v-if="branchLabel" class="sidebar-branch" :title="branchLabel.name">
                <span class="sidebar-branch-dot" :class="{ all: branchLabel.all }" />
                <span class="min-w-0">
                    <small>Sucursal</small>
                    <strong>{{ branchLabel.name }}</strong>
                </span>
            </div>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />

            <NavUser />
        </SidebarFooter>
    </Sidebar>

    <slot />
</template>