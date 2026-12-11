<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

import {
    LayoutDashboard,
    Ticket,
    TriangleAlert,
    Settings2,
    CalendarDays,
    History,
    FileText,
    ChartNoAxesCombined,
    Users,
} from '@lucide/vue';

import AppLogo from '@/components/AppLogo.vue';
import NavUser from '@/components/NavUser.vue';

import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarSeparator,
} from '@/components/ui/sidebar';

import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

type MenuItem = NavItem & {
    badge?: string | number;
    exact?: boolean;
};

type MenuGroup = {
    label: string;
    items: MenuItem[];
};

type AuthUser = {
    id?: number;
    name?: string;
    is_role?: number | string;
    is_ticketing_staff?: boolean | number | string;
};

const page = usePage();

// Ambil informasi pengguna yang dibagikan melalui Inertia.
const authUser = computed(() => {
    const props = page.props as unknown as {
        auth?: {
            user?: AuthUser | null;
        };
    };

    return props.auth?.user ?? null;
});

/*
|--------------------------------------------------------------------------
| MENU KPI BERDASARKAN AKUN
|--------------------------------------------------------------------------
|
| Role 3 + is_ticketing_staff = 1:
|   KPI Saya
|
| Role 3 + is_ticketing_staff = 0:
|   KPI Karyawan
|
| Role selain 3:
|   Tidak menampilkan menu KPI.
|
*/

const kpiMenuItem = computed<MenuItem | null>(() => {
    const role = Number(authUser.value?.is_role);
    const isTicketingStaff = Number(authUser.value?.is_ticketing_staff);

    if (role !== 3) {
        return null;
    }

    if (isTicketingStaff === 1) {
        return {
            title: 'KPI Saya',
            href: '/kpi-saya',
            icon: ChartNoAxesCombined,
            exact: true,
        };
    }

    if (isTicketingStaff === 0) {
        return {
            title: 'KPI Karyawan',
            href: '/kpi-karyawan',
            icon: Users,
            exact: true,
        };
    }

    return null;
});

/*
|--------------------------------------------------------------------------
| MENU SIDEBAR
|--------------------------------------------------------------------------
*/

const menuGroups = computed<MenuGroup[]>(() => [
    {
        label: 'Platform',
        items: [
            {
                title: 'Dashboard',
                href: dashboard(),
                icon: LayoutDashboard,
                exact: true,
            },
            ...(kpiMenuItem.value ? [kpiMenuItem.value] : []),
        ],
    },
    {
        label: 'Layanan',
        items: [
            {
                title: 'Ticket',
                href: '/tickets',
                icon: Ticket,
            },
            {
                title: 'Laporan Tiket & Kendala',
                href: '/reports/ticket-disruptions',
                icon: FileText,
                exact: true,
            },
        ],
    },
    {
        label: 'Manajemen SLA',
        items: [
            {
                title: 'Pengaturan Target SLA',
                href: '/sla-rules',
                icon: Settings2,
            },
            {
                title: 'Laporan SLA Bulanan',
                href: '/sla-reports',
                icon: CalendarDays,
                exact: true,
            },
            {
                title: 'Riwayat Laporan SLA',
                href: '/sla-reports/history',
                icon: History,
            },
        ],
    },
    {
        label: 'Master data',
        items: [
            {
                title: 'Kendala',
                href: '/master/kendala',
                icon: TriangleAlert,
            },
        ],
    },
]);

/*
|--------------------------------------------------------------------------
| ACTIVE MENU
|--------------------------------------------------------------------------
*/

// href bisa berupa string atau objek Wayfinder ({ url, method })
const toPath = (href: MenuItem['href']): string => {
    const raw = typeof href === 'string' ? href : href.url;
    const path = raw.split('?')[0];

    return path.length > 1 ? path.replace(/\/+$/, '') : path;
};

const currentPath = computed(() => toPath(page.url));

const isActive = (item: MenuItem): boolean => {
    const target = toPath(item.href);

    if (item.exact) {
        return currentPath.value === target;
    }

    return (
        currentPath.value === target ||
        currentPath.value.startsWith(`${target}/`)
    );
};
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader class="pb-1">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        size="lg"
                        as-child
                        class="rounded-xl transition-colors hover:bg-sidebar-accent"
                    >
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="overflow-x-hidden">
            <template v-for="(group, index) in menuGroups" :key="group.label">
                <!-- Separator antar kelompok menu -->
                <SidebarSeparator
                    v-if="index > 0"
                    class="mx-4 my-1 w-auto border-t border-dashed border-sidebar-border bg-transparent"
                />

                <SidebarGroup>
                    <SidebarGroupLabel
                        class="px-3 text-xs font-medium text-sidebar-foreground/50"
                    >
                        {{ group.label }}
                    </SidebarGroupLabel>

                    <SidebarGroupContent>
                        <SidebarMenu class="gap-1">
                            <SidebarMenuItem
                                v-for="item in group.items"
                                :key="item.title"
                                class="relative"
                            >
                                <!-- Penanda menu aktif -->
                                <span
                                    v-if="isActive(item)"
                                    aria-hidden="true"
                                    class="absolute top-1/2 -left-2 h-5 w-1 -translate-y-1/2 rounded-r-full bg-amber-500 group-data-[collapsible=icon]:hidden"
                                />

                                <SidebarMenuButton
                                    as-child
                                    :is-active="isActive(item)"
                                    :tooltip="item.title"
                                    class="h-10 rounded-xl px-3 text-sidebar-foreground/70 transition-colors duration-150 hover:bg-sidebar-accent hover:text-sidebar-foreground focus-visible:ring-2 focus-visible:ring-amber-500/60 focus-visible:outline-none data-[active=true]:bg-sidebar-accent data-[active=true]:font-medium data-[active=true]:text-sidebar-foreground [&>svg]:transition-colors data-[active=true]:[&>svg]:text-amber-600 dark:data-[active=true]:[&>svg]:text-amber-400"
                                >
                                    <Link :href="item.href">
                                        <component :is="item.icon" />
                                        <span>{{ item.title }}</span>
                                    </Link>
                                </SidebarMenuButton>

                                <SidebarMenuBadge
                                    v-if="item.badge"
                                    class="rounded-full bg-amber-500/15 px-1.5 text-amber-700 dark:text-amber-300"
                                >
                                    {{ item.badge }}
                                </SidebarMenuBadge>
                            </SidebarMenuItem>
                        </SidebarMenu>
                    </SidebarGroupContent>
                </SidebarGroup>
            </template>
        </SidebarContent>

        <SidebarFooter>
            <SidebarSeparator
                class="mx-2 w-auto border-t border-dashed border-sidebar-border bg-transparent"
            />

            <NavUser />
        </SidebarFooter>
    </Sidebar>

    <slot />
</template>
