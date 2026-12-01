import logo from "../../imports/cooling_tower_airconditioning_services_logo-1.jpg";

const Icon = ({ d, size = 18 }) => (
    <svg
        width={size}
        height={size}
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        strokeWidth={1.8}
        strokeLinecap="round"
        strokeLinejoin="round"
    >
        <path d={d} />
    </svg>
);

const ic = {
    close: "M18 6L6 18 M6 6l12 12",
    dashboard:
        "M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z M9 22V12h6v10",
    bookings:
        "M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01",
    business:
        "M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4",
    staff:
        "M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2 M12 11a4 4 0 100-8 4 4 0 000 8z",
    materials:
        "M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z",
    checklists:
        "M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4",
    acunits: "M14 14.76V3.5a2.5 2.5 0 00-5 0v11.26a4.5 4.5 0 105 0z",
    ac_unit_orders: "M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z M3 6h18 M16 10a4 4 0 01-8 0",
    sales: "M18 20V10 M12 20V4 M6 20v-6",
    documents:
        "M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z M14 2v6h6 M16 13H8 M16 17H8 M10 9H8",
    announcements: "M3 11l19-9-9 19-2-8-8-2z",
    logs: "M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z",
    logout: "M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4 M16 17l5-5-5-5 M21 12H9",
    performance: "M22 12h-4l-3 9L9 3l-3 9H2",
    catalog: "M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01",
    teams: "M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z",
    certificates: "M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z",
    reports: "M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z",
    my_customers: "M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2 M9 11a4 4 0 100-8 4 4 0 000 8z M23 21v-2a4 4 0 00-3-3.87 M16 3.13a4 4 0 010 7.75",
    calendar_summary: "M8 2v4 M16 2v4 M3 10h18 M5 4h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V6a2 2 0 012-2z",
    history: "M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z",
};

const navItems = [
    { id: "dashboard", label: "Dashboard", icon: ic.dashboard },
    { id: "bookings", label: "Bookings", icon: ic.bookings },
    { id: "calendar_summary", label: "Calendar Summary", icon: ic.calendar_summary },
    { id: "my_customers", label: "My Customers", icon: ic.my_customers },
    { id: "business_customer", label: "Business Customer", icon: ic.business },
    { id: "reports", label: "Customer Reports & Chat", icon: ic.reports },
    { id: "catalog", label: "Services & Catalog", icon: ic.catalog },
    { id: "teams", label: "Technician Teams", icon: ic.teams },
    { id: "certificates", label: "Certificate Monitoring", icon: ic.certificates },
    { id: "staff", label: "Staff Accounts", icon: ic.staff },
    { id: "materials", label: "Materials & Tools", icon: ic.materials },
    { id: "checklists", label: "Checklists & Dispatches", icon: ic.checklists },
    { id: "ac_unit_orders", label: "AC Unit Orders", icon: ic.ac_unit_orders },
    { id: "acunits", label: "AC Units Inventory", icon: ic.acunits },
    { id: "sales", label: "Sales & Records", icon: ic.sales },
    { id: "documents", label: "Documents / Forms", icon: ic.documents },
    { id: "announcements", label: "Announcements", icon: ic.announcements },
    { id: "logs", label: "Activity Logs", icon: ic.logs },
    { id: "performance", label: "Performance", icon: ic.performance },
    { id: "history", label: "History", icon: ic.history },
    { id: "profile", label: "My Profile", icon: ic.staff },
];

function Sidebar({
    activePage,
    onNavigate,
    collapsed,
    onLogout,
    badges = {},
    isMobile = false,
    mobileOpen = false,
    onMobileClose = () => {},
}) {
    const sidebarStyle = isMobile
        ? {
              width: 260,
              height: "100vh",
              position: "fixed",
              top: 0,
              left: 0,
              background: "#10213F",
              display: "flex",
              flexDirection: "column",
              overflow: "hidden",
              flexShrink: 0,
              zIndex: 40,
              transform: mobileOpen ? "translateX(0)" : "translateX(-100%)",
              transition: "transform 0.22s ease",
              borderRight: "1px solid rgba(255, 255, 255, 0.08)",
          }
        : {
              width: collapsed ? 72 : 252,
              minHeight: "100vh",
              background: "#10213F",
              display: "flex",
              flexDirection: "column",
              transition: "width 0.22s ease",
              overflow: "hidden",
              flexShrink: 0,
              zIndex: 10,
              borderRight: "1px solid rgba(255, 255, 255, 0.08)",
          };

    return (
        <aside style={sidebarStyle}>
            {/* Brand Header */}
            <div
                style={{
                    padding: collapsed && !isMobile ? "16px 14px" : "16px 18px",
                    display: "flex",
                    alignItems: "center",
                    justifyContent: collapsed && !isMobile ? "center" : "space-between",
                    gap: 12,
                    borderBottom: "1px solid rgba(255, 255, 255, 0.08)",
                    minHeight: 68,
                    flexShrink: 0,
                }}
            >
                <div
                    style={{
                        display: "flex",
                        alignItems: "center",
                        gap: 11,
                        overflow: "hidden",
                    }}
                >
                    <div
                        style={{
                            width: 40,
                            height: 40,
                            borderRadius: 10,
                            background: "#FFFFFF",
                            display: "flex",
                            alignItems: "center",
                            justifyContent: "center",
                            padding: 4,
                            flexShrink: 0,
                        }}
                    >
                        <img
                            src={logo}
                            alt="Cooling Tower Logo"
                            style={{
                                width: "100%",
                                height: "100%",
                                objectFit: "contain",
                                borderRadius: 6,
                            }}
                        />
                    </div>
                    {(!collapsed || isMobile) && (
                        <div style={{ overflow: "hidden" }}>
                            <p
                                style={{
                                    fontSize: 14,
                                    fontWeight: 700,
                                    color: "#FFFFFF",
                                    whiteSpace: "nowrap",
                                    lineHeight: 1.2,
                                    margin: 0,
                                    letterSpacing: "-0.01em",
                                }}
                            >
                                Cooling Tower
                            </p>
                            <p
                                style={{
                                    fontSize: 11,
                                    color: "#93C5FD",
                                    fontWeight: 500,
                                    whiteSpace: "nowrap",
                                    lineHeight: 1.3,
                                    margin: "2px 0 0",
                                }}
                            >
                                Airconditioning Services
                            </p>
                        </div>
                    )}
                </div>

                {isMobile && (
                    <button
                        onClick={onMobileClose}
                        aria-label="Close navigation"
                        style={{
                            width: 32,
                            height: 32,
                            border: "1px solid rgba(255, 255, 255, 0.14)",
                            borderRadius: 8,
                            background: "rgba(255, 255, 255, 0.08)",
                            color: "#FFFFFF",
                            display: "flex",
                            alignItems: "center",
                            justifyContent: "center",
                            cursor: "pointer",
                            flexShrink: 0,
                        }}
                    >
                        <Icon d={ic.close} size={16} />
                    </button>
                )}
            </div>

            {/* Navigation Links */}
            <nav
                className="sidebar-scrollbar"
                style={{
                    flex: 1,
                    padding: "12px 10px",
                    overflowY: "auto",
                    overflowX: "hidden",
                }}
            >
                {navItems.map((item) => {
                    const isActive = activePage === item.id;
                    const badgeCount = Number(badges[item.id] ?? 0);
                    const hasBadge =
                        Number.isFinite(badgeCount) && badgeCount > 0;
                    const badgeLabel = badgeCount > 99 ? "99+" : badgeCount;

                    return (
                        <button
                            key={item.id}
                            onClick={() => onNavigate(item.id)}
                            title={collapsed && !isMobile ? item.label : undefined}
                            style={{
                                display: "flex",
                                alignItems: "center",
                                gap: collapsed && !isMobile ? 0 : 12,
                                width: "100%",
                                padding:
                                    collapsed && !isMobile
                                        ? "10px 0"
                                        : "10px 12px",
                                justifyContent:
                                    collapsed && !isMobile
                                        ? "center"
                                        : "flex-start",
                                borderRadius: 10,
                                border: "none",
                                background: isActive
                                    ? "#2563EB"
                                    : "transparent",
                                cursor: "pointer",
                                transition: "background-color 0.15s ease, color 0.15s ease",
                                marginBottom: 4,
                                position: "relative",
                                color: isActive ? "#FFFFFF" : "rgba(255, 255, 255, 0.80)",
                            }}
                            onMouseEnter={(e) => {
                                if (!isActive) {
                                    e.currentTarget.style.color = "#FFFFFF";
                                    e.currentTarget.style.background = "rgba(255, 255, 255, 0.08)";
                                }
                            }}
                            onMouseLeave={(e) => {
                                if (!isActive) {
                                    e.currentTarget.style.color = "rgba(255, 255, 255, 0.80)";
                                    e.currentTarget.style.background = "transparent";
                                }
                            }}
                        >
                            <span
                                style={{
                                    flexShrink: 0,
                                    display: "flex",
                                    alignItems: "center",
                                    justifyContent: "center",
                                    width: 20,
                                    height: 20,
                                    color: isActive ? "#FFFFFF" : "rgba(255, 255, 255, 0.78)",
                                }}
                            >
                                <Icon d={item.icon} size={18} />
                            </span>
                            {(!collapsed || isMobile) && (
                                <span
                                    style={{
                                        fontSize: 13.5,
                                        fontWeight: isActive ? 600 : 500,
                                        flex: 1,
                                        textAlign: "left",
                                        whiteSpace: "nowrap",
                                        overflow: "hidden",
                                        textOverflow: "ellipsis",
                                    }}
                                >
                                    {item.label}
                                </span>
                            )}
                            {(!collapsed || isMobile) && hasBadge ? (
                                <span
                                    style={{
                                        flexShrink: 0,
                                        background: isActive ? "#FFFFFF" : "#D97706",
                                        color: isActive ? "#2563EB" : "#FFFFFF",
                                        fontSize: 11,
                                        fontWeight: 700,
                                        minWidth: 20,
                                        height: 20,
                                        padding: "0 6px",
                                        borderRadius: 999,
                                        display: "flex",
                                        alignItems: "center",
                                        justifyContent: "center",
                                    }}
                                >
                                    {badgeLabel}
                                </span>
                            ) : collapsed && hasBadge ? (
                                <span
                                    style={{
                                        position: "absolute",
                                        top: 7,
                                        right: 10,
                                        width: 7,
                                        height: 7,
                                        background: "#F59E0B",
                                        borderRadius: "50%",
                                    }}
                                />
                            ) : null}
                        </button>
                    );
                })}
            </nav>
        </aside>
    );
}

export default Sidebar;
