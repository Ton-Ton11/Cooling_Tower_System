import { router, usePage } from "@inertiajs/react";
import { useCallback, useEffect, useMemo, useState } from "react";
import Modal from "../Components/Modal";
import Toast from "../Components/Toast";
import Sidebar from "./Sidebar";
import Topbar from "./Topbar";
import Overview from "../Pages/SuperAdmin/Overview";
import Bookings from "../Pages/Shared/Bookings";
import BusinessCustomerVerification from "../Pages/Shared/BusinessCustomerVerification";
import StaffAccounts from "../Pages/Shared/StaffAccounts";
import MaterialsTools from "../Pages/Shared/MaterialsTools";
import Checklists from "../Pages/Shared/Checklists";
import AcUnits from "../Pages/Shared/AcUnits";
import AcUnitOrders from "../Pages/Shared/AcUnitOrders";
import SalesRecords from "../Pages/Shared/SalesRecords";
import Documents from "../Pages/Shared/Documents";
import Announcements from "../Pages/Shared/Announcements";
import ActivityLogs from "../Pages/Shared/ActivityLogs";
import Performance from "../Pages/Shared/Performance";
import ServiceCatalog from "../Pages/Shared/ServiceCatalog";
import TeamManagement from "../Pages/Shared/TeamManagement";
import CertificateMonitoring from "../Pages/Shared/CertificateMonitoring";
import CustomerReports from "../Pages/Shared/CustomerReports";
import MyCustomers from "../Pages/Shared/MyCustomers";
import CalendarSummary from "../Pages/Shared/CalendarSummary";
import UserProfileSettings from "../Pages/Shared/UserProfileSettings";
import UserHistory from "../Pages/Shared/UserHistory";
import { recordUserActivity } from "../utils/userActivityHistory";
import {
    SUPER_ADMIN_ENDPOINTS,
    extractErrorMessage,
} from "../utils/superAdmin";

let toastIdCounter = 1;

function Shell() {
    const pageProps = usePage()?.props || {};
    const currentUser = pageProps.auth?.user || null;
    const [activePage, setActivePage] = useState("dashboard");
    const [collapsed, setCollapsed] = useState(false);
    const [showLogout, setShowLogout] = useState(false);
    const [toasts, setToasts] = useState([]);
    const [isMobile, setIsMobile] = useState(false);
    const [mobileSidebarOpen, setMobileSidebarOpen] = useState(false);
    const [dashboardData, setDashboardData] = useState(null);
    const [dashboardLoading, setDashboardLoading] = useState(true);
    const [navMeta, setNavMeta] = useState(null);
    const [navNonce, setNavNonce] = useState(0);

    useEffect(() => {
        const onResize = () => {
            const mobile = window.innerWidth < 1024;
            setIsMobile(mobile);
            if (!mobile) {
                setMobileSidebarOpen(false);
            }
        };

        onResize();
        window.addEventListener("resize", onResize);

        return () => window.removeEventListener("resize", onResize);
    }, []);

    const addToast = useCallback((message, variant = "success") => {
        const id = toastIdCounter++;
        setToasts((prev) => {
            // Deduplicate: replace identical recent message or append if unique
            const filtered = prev.filter(
                (t) => !(t.message === message && t.variant === variant),
            );
            return [...filtered, { id, message, variant }];
        });
    }, []);

    const dismissToast = useCallback((id) => {
        setToasts((prev) => prev.filter((toast) => toast.id !== id));
    }, []);

    const refreshDashboardData = useCallback(
        async (showLoader = true, notifyOnError = true) => {
            if (showLoader) {
                setDashboardLoading(true);
            }

            try {
                const { data } = await window.axios.get(
                    SUPER_ADMIN_ENDPOINTS.dashboard,
                );
                setDashboardData(data);
            } catch (error) {
                if (notifyOnError) {
                    addToast(
                        extractErrorMessage(
                            error,
                            "Unable to load the dashboard overview.",
                        ),
                        "error",
                    );
                }
            } finally {
                setDashboardLoading(false);
            }
        },
        [addToast],
    );

    useEffect(() => {
        refreshDashboardData(true);
    }, [refreshDashboardData]);

    useEffect(() => {
        const intervalId = setInterval(() => {
            if (document.visibilityState === "visible") {
                refreshDashboardData(false, false);
            }
        }, 30000);
        const onVisible = () => {
            if (document.visibilityState === "visible") {
                refreshDashboardData(false, false);
            }
        };
        document.addEventListener("visibilitychange", onVisible);
        return () => {
            clearInterval(intervalId);
            document.removeEventListener("visibilitychange", onVisible);
        };
    }, [refreshDashboardData]);

    const onNavigate = useCallback(
        (page, meta = null) => {
            setNavMeta(meta || null);
            setActivePage(page);
            setNavNonce((n) => n + 1);

            if (isMobile) {
                setMobileSidebarOpen(false);
            }
        },
        [isMobile],
    );

    const handleDataChanged = useCallback(() => {
        refreshDashboardData(false, false);
    }, [refreshDashboardData]);

    const handleLogout = useCallback(() => {
        setShowLogout(false);
        router.post(
            "/logout",
            {},
            {
                preserveScroll: true,
                onError: () =>
                    addToast("Unable to log out right now.", "error"),
            },
        );
    }, [addToast]);

    const sidebarBadges = useMemo(
        () => ({
            bookings: dashboardData?.stats?.pending_bookings ?? 0,
            business_customer:
                dashboardData?.stats?.pending_business_verifications ?? 0,
            checklists: dashboardData?.stats?.pending_checklists ?? 0,
            announcements: dashboardData?.stats?.announcements ?? 0,
            reports:
                (dashboardData?.stats?.pending_reports ?? 0) +
                (dashboardData?.stats?.unread_customer_chat ?? 0),
        }),
        [dashboardData],
    );

    const pageComponents = {
        dashboard: (
            <Overview
                addToast={addToast}
                onNavigate={onNavigate}
                dashboardData={dashboardData}
                isLoading={dashboardLoading}
                onRefresh={() => refreshDashboardData(true)}
            />
        ),
        bookings: (
            <Bookings
                key={`superadmin-bookings-${navNonce}`}
                addToast={addToast}
                onDataChanged={handleDataChanged}
                defaultTab="All"
            />
        ),
        calendar_summary: (
            <CalendarSummary
                key={`superadmin-calendar-${navNonce}`}
                addToast={addToast}
                endpoints={SUPER_ADMIN_ENDPOINTS}
            />
        ),
        my_customers: (
            <MyCustomers
                key={`superadmin-customers-${navNonce}`}
                addToast={addToast}
                endpoints={SUPER_ADMIN_ENDPOINTS}
            />
        ),
        business_customer: (
            <BusinessCustomerVerification
                key={`superadmin-b2b-${navNonce}`}
                addToast={addToast}
                onDataChanged={handleDataChanged}
                endpoints={SUPER_ADMIN_ENDPOINTS}
            />
        ),
        reports: (
            <CustomerReports
                key={`superadmin-reports-${navNonce}`}
                addToast={addToast}
                onDataChanged={handleDataChanged}
                endpoints={SUPER_ADMIN_ENDPOINTS}
            />
        ),
        catalog: (
            <ServiceCatalog
                addToast={addToast}
                onDataChanged={handleDataChanged}
                endpoints={SUPER_ADMIN_ENDPOINTS}
            />
        ),
        teams: (
            <TeamManagement
                addToast={addToast}
                endpoints={SUPER_ADMIN_ENDPOINTS}
                onDataChanged={handleDataChanged}
            />
        ),
        certificates: (
            <CertificateMonitoring
                addToast={addToast}
                onDataChanged={handleDataChanged}
            />
        ),
        staff: (
            <StaffAccounts
                addToast={addToast}
                onDataChanged={handleDataChanged}
            />
        ),
        materials: (
            <MaterialsTools
                addToast={addToast}
                onDataChanged={handleDataChanged}
                currentUser={currentUser}
            />
        ),
        checklists: (
            <Checklists
                addToast={addToast}
                onDataChanged={handleDataChanged}
                endpoints={SUPER_ADMIN_ENDPOINTS}
                currentUser={currentUser}
                onNavigate={onNavigate}
                navMeta={navMeta}
            />
        ),
        ac_unit_orders: (
            <AcUnitOrders
                key={`superadmin-unit-orders-${navNonce}`}
                addToast={addToast}
                onDataChanged={handleDataChanged}
                endpoints={SUPER_ADMIN_ENDPOINTS}
                onNavigate={onNavigate}
            />
        ),
        acunits: (
            <AcUnits addToast={addToast} onDataChanged={handleDataChanged} />
        ),
        sales: <SalesRecords addToast={addToast} />,
        documents: (
            <Documents
                addToast={addToast}
                endpoints={SUPER_ADMIN_ENDPOINTS}
                currentUser={currentUser}
                onNavigate={onNavigate}
                navMeta={navMeta}
            />
        ),
        announcements: (
            <Announcements
                addToast={addToast}
                onDataChanged={handleDataChanged}
            />
        ),
        logs: <ActivityLogs addToast={addToast} />,
        performance: <Performance addToast={addToast} />,
        history: (
            <UserHistory
                onNavigate={onNavigate}
                currentUser={currentUser}
                addToast={addToast}
            />
        ),
        profile: <UserProfileSettings addToast={addToast} />,
    };

    useEffect(() => {
        if (activePage && activePage !== "history") {
            recordUserActivity(currentUser?.id || currentUser?.user_id, {
                pageId: activePage,
                icon: activePage,
            });
        }
    }, [activePage, currentUser]);

    return (
        <div
            style={{
                display: "flex",
                height: "100vh",
                overflow: "hidden",
                position: "relative",
            }}
        >
            <Sidebar
                activePage={activePage}
                onNavigate={onNavigate}
                collapsed={isMobile ? false : collapsed}
                onLogout={() => setShowLogout(true)}
                badges={sidebarBadges}
                isMobile={isMobile}
                mobileOpen={mobileSidebarOpen}
                onMobileClose={() => setMobileSidebarOpen(false)}
            />

            {isMobile && mobileSidebarOpen && (
                <div
                    onClick={() => setMobileSidebarOpen(false)}
                    style={{
                        position: "fixed",
                        inset: 0,
                        background: "rgba(15, 23, 42, 0.45)",
                        zIndex: 19,
                    }}
                />
            )}

            <div
                style={{
                    flex: 1,
                    display: "flex",
                    flexDirection: "column",
                    overflow: "hidden",
                }}
            >
                <Topbar
                    collapsed={collapsed}
                    isMobile={isMobile}
                    onNavigate={onNavigate}
                    addToast={addToast}
                    onLogout={() => setShowLogout(true)}
                    onToggleSidebar={() => {
                        if (isMobile) {
                            setMobileSidebarOpen((open) => !open);
                            return;
                        }

                        setCollapsed((current) => !current);
                    }}
                />
                <main
                    className="role-shell-main"
                    style={{
                        flex: 1,
                        overflow: "auto",
                        padding: isMobile ? 12 : 24,
                    }}
                >
                    {pageComponents[activePage]}
                </main>
            </div>

            <Modal
                open={showLogout}
                title="Confirm Logout"
                message="Are you sure you want to log out of the Super Admin dashboard?"
                confirmLabel="Yes, Logout"
                cancelLabel="Cancel"
                variant="danger"
                onConfirm={handleLogout}
                onCancel={() => setShowLogout(false)}
            />

            <Toast toasts={toasts} onDismiss={dismissToast} />
        </div>
    );
}

export default Shell;
