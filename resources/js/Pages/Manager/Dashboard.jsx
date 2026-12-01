import RoleShell from '../../Layouts/RoleShell';
import Overview from './Overview';
import Bookings from '../Shared/Bookings';
import Checklists from '../Shared/Checklists';
import BusinessCustomerVerification from '../Shared/BusinessCustomerVerification';
import SalesRecords from '../Shared/SalesRecords';
import Documents from '../Shared/Documents';
import ServiceCatalog from '../Shared/ServiceCatalog';
import Announcements from '../Shared/Announcements';
import Performance from '../Shared/Performance';
import CertificateMonitoring from '../Shared/CertificateMonitoring';
import CustomerReports from '../Shared/CustomerReports';
import MyCustomers from '../Shared/MyCustomers';
import CalendarSummary from '../Shared/CalendarSummary';
import AcUnitOrders from '../Shared/AcUnitOrders';
import { MANAGER_ENDPOINTS } from '../../utils/superAdmin';

const ic = {
    dashboard: "M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z M9 22V12h6v10",
    bookings: "M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01",
    calendar_summary: "M8 2v4 M16 2v4 M3 10h18 M5 4h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V6a2 2 0 012-2z",
    my_customers: "M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2 M9 11a4 4 0 100-8 4 4 0 000 8z M23 21v-2a4 4 0 00-3-3.87 M16 3.13a4 4 0 010 7.75",
    checklists: "M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4",
    ac_unit_orders: "M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z M3 6h18 M16 10a4 4 0 01-8 0",
    business: "M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4",
    sales: "M18 20V10 M12 20V4 M6 20v-6",
    documents: "M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z M14 2v6h6 M16 13H8 M16 17H8 M10 9H8",
    catalog: "M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01",
    certificates: "M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z",
    reports: "M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z",
    announcements: "M3 11l19-9-9 19-2-8-8-2z",
    performance: "M22 12h-4l-3 9L9 3l-3 9H2",
};

const navItems = [
    { id: "dashboard", label: "Dashboard", icon: ic.dashboard },
    { id: "bookings", label: "Bookings", icon: ic.bookings },
    { id: "calendar_summary", label: "Calendar Summary", icon: ic.calendar_summary },
    { id: "my_customers", label: "My Customers", icon: ic.my_customers },
    { id: "checklists", label: "Checklists", icon: ic.checklists },
    { id: "ac_unit_orders", label: "AC Unit Orders", icon: ic.ac_unit_orders },
    { id: "business_customer", label: "Business Customer", icon: ic.business },
    { id: "reports", label: "Customer Reports & Chat", icon: ic.reports },
    { id: "certificates", label: "Certificate Monitoring", icon: ic.certificates },
    { id: "sales", label: "Sales & Records", icon: ic.sales },
    { id: "documents", label: "Documents / Forms", icon: ic.documents },
    { id: "catalog", label: "Services & Catalog", icon: ic.catalog },
    { id: "performance", label: "Performance", icon: ic.performance },
    { id: "announcements", label: "Announcements", icon: ic.announcements },
];

export default function Dashboard() {
    const buildPageComponents = ({ addToast, handleDataChanged, dashboardData, dashboardLoading, onNavigate, refreshDashboardData, currentUser, navMeta, navNonce }) => ({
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
                key={`manager-bookings-${navNonce || 0}`}
                addToast={addToast}
                onDataChanged={handleDataChanged}
                endpoints={MANAGER_ENDPOINTS}
                navMeta={navMeta}
                defaultTab="All"
            />
        ),
        calendar_summary: (
            <CalendarSummary
                key={`manager-calendar-${navNonce || 0}`}
                addToast={addToast}
                endpoints={MANAGER_ENDPOINTS}
            />
        ),
        my_customers: (
            <MyCustomers
                key={`manager-customers-${navNonce || 0}`}
                addToast={addToast}
                endpoints={MANAGER_ENDPOINTS}
            />
        ),
        checklists: (
            <Checklists
                key={`manager-checklists-${navNonce || 0}`}
                addToast={addToast}
                onDataChanged={handleDataChanged}
                endpoints={MANAGER_ENDPOINTS}
                currentUser={currentUser}
                onNavigate={onNavigate}
                navMeta={navMeta}
            />
        ),
        ac_unit_orders: (
            <AcUnitOrders
                key={`manager-unit-orders-${navNonce || 0}`}
                addToast={addToast}
                onDataChanged={handleDataChanged}
                endpoints={MANAGER_ENDPOINTS}
                onNavigate={onNavigate}
            />
        ),
        business_customer: (
            <BusinessCustomerVerification
                key={`manager-b2b-${navNonce || 0}`}
                addToast={addToast}
                onDataChanged={handleDataChanged}
                endpoints={MANAGER_ENDPOINTS}
            />
        ),
        reports: (
            <CustomerReports
                key={`manager-reports-${navNonce || 0}`}
                addToast={addToast}
                onDataChanged={handleDataChanged}
                endpoints={MANAGER_ENDPOINTS}
                initialSubTab={navMeta?.subTab || "reports"}
            />
        ),
        certificates: (
            <CertificateMonitoring
                addToast={addToast}
                onDataChanged={handleDataChanged}
            />
        ),
        sales: (
            <SalesRecords
                addToast={addToast}
                endpoints={MANAGER_ENDPOINTS}
            />
        ),
        documents: (
            <Documents
                addToast={addToast}
                endpoints={MANAGER_ENDPOINTS}
                currentUser={currentUser}
                navMeta={navMeta}
                onNavigate={onNavigate}
            />
        ),
        catalog: (
            <ServiceCatalog
                addToast={addToast}
                onDataChanged={handleDataChanged}
                endpoints={MANAGER_ENDPOINTS}
            />
        ),
        performance: (
            <Performance
                addToast={addToast}
                endpoints={MANAGER_ENDPOINTS}
            />
        ),
        announcements: (
            <Announcements
                addToast={addToast}
                onDataChanged={handleDataChanged}
                endpoints={MANAGER_ENDPOINTS}
            />
        ),
    });

    return (
        <RoleShell
            navItems={navItems}
            buildPageComponents={buildPageComponents}
            dashboardEndpoint={MANAGER_ENDPOINTS.dashboard}
            defaultPage="dashboard"
        />
    );
}
