import RoleOutlet from "../../shell/layouts/RoleOutlet.vue";

/** @type {import('../../shell/roles/contract.js').RoleModule} */
const module = {
    role: "kitchen",
    home: "production-queue",
    nav: [
        { label: "Очередь", routeName: "production-queue", icon: "production", order: 0 },
        { label: "Станции (пилот)", routeName: "production-stations", icon: "production", order: 1 },
        { label: "Заказы кухни", routeName: "production-kitchen-orders", icon: "production", order: 2 },
        { label: "Склад", routeName: "production-warehouse", icon: "warehouse", order: 3 },
    ],
    routes: [
        {
            path: "/production",
            component: RoleOutlet,
            meta: { role: "kitchen" },
            children: [
                {
                    path: "",
                    redirect: { name: "production-queue" },
                },
                {
                    path: "queue",
                    name: "production-queue",
                    component: () => import("./screens/QueueScreen.vue"),
                    meta: { role: "kitchen" },
                },
                {
                    path: "ticket/:orderId",
                    name: "production-ticket",
                    component: () => import("./screens/TicketScreen.vue"),
                    meta: { role: "kitchen" },
                },
                {
                    path: "stations",
                    name: "production-stations",
                    component: () => import("./screens/StationScreen.vue"),
                    meta: { role: "kitchen" },
                },
                {
                    path: "kitchen-orders",
                    name: "production-kitchen-orders",
                    component: () => import("./screens/KitchenOrdersScreen.vue"),
                    meta: { role: "kitchen" },
                },
                {
                    path: "warehouse",
                    name: "production-warehouse",
                    component: () => import("./screens/WarehouseReadScreen.vue"),
                    meta: { role: "kitchen" },
                },
                {
                    path: "warehouse/items/:branchId/:id",
                    name: "production-warehouse-item",
                    component: () => import("./screens/WarehouseBranchItemReadScreen.vue"),
                    meta: { role: "kitchen" },
                },
            ],
        },
    ],
};

export default module;
