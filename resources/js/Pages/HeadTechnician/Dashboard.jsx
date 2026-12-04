import RoleShell from '../../Layouts/RoleShell';
import Overview from '../Technician/Overview';
import Jobs from '../Technician/Jobs';
import Tools from '../Technician/Tools';
import Performance from '../Technician/Performance';
import Announcements from '../Shared/Announcements';
import TeamManagement from '../Shared/TeamManagement';
import CertificateMonitoring from '../Shared/CertificateMonitoring';
import MyCustomers from '../Shared/MyCustomers';
import CalendarSummary from '../Shared/CalendarSummary';
import { HEAD_TECHNICIAN_ENDPOINTS, TECHNICIAN_ENDPOINTS } from '../../utils/superAdmin';

const ic = {
    dashboard: "M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z M9 22V12h6v10",
    bookings: "M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2",
    calendar_summary: "M8 2v4 M16 2v4 M3 10h18 M5 4h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V6a2 2 0 012-2z",
    my_customers: "M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2 M9 11a4 4 0 100-8 4 4 0 000 8z M23 21v-2a4 4 0 00-3-3.87 M16 3.13a4 4 0 010 7.75",
    tools: "M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z",
    teams: "M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z",
    certificates: "M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z",
    performance: "M22 12h-4l-3 9L9 3l-3 9H2",
    announcements: "M3 11l19-9-9 19-2-8-8-2z",
};

const navItems = [
    { id: "dashboard", label: "Dashboard", icon: ic.dashboard },
    { id: "bookings", label: "My Jobs and Checklist", icon: ic.bookings },
    { id: "calendar_summary", label: "Calendar Summary", icon: ic.calendar_summary },
    { id: "my_customers", label: "My Customers", icon: ic.my_customers },
    { id: "tools", label: "My Tools", icon: ic.tools },
    { id: "certificates", label: "Certificate Monitoring", icon: ic.certificates },
    { id: "teams", label: "Team Management", icon: ic.teams },
    { id: "performance", label: "My Performance", icon: ic.performance },
    { id: "announcements", label: "Announcements", icon: ic.announcements },
];

export default function Dashboard() {
    const buildPageComponents = ({ addToast, handleDataChanged, dashboardData, dashboardLoading, onNavigate, refreshDashboardData }) => ({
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
            <Jobs
                addToast={addToast}
                onDataChanged={handleDataChanged}
                onNavigate={onNavigate}
            />
        ),
        calendar_summary: (
            <CalendarSummary
                addToast={addToast}
                endpoints={HEAD_TECHNICIAN_ENDPOINTS}
            />
        ),
        my_customers: (
            <MyCustomers
                addToast={addToast}
                endpoints={HEAD_TECHNICIAN_ENDPOINTS}
            />
        ),
        tools: (
            <Tools
                addToast={addToast}
                onNavigate={onNavigate}
                onDataChanged={handleDataChanged}
            />
        ),
        certificates: (
            <CertificateMonitoring
                addToast={addToast}
                onDataChanged={handleDataChanged}
            />
        ),
        teams: (
            <TeamManagement
                addToast={addToast}
                endpoints={HEAD_TECHNICIAN_ENDPOINTS}
                onDataChanged={handleDataChanged}
            />
        ),
        performance: (
            <Performance
                addToast={addToast}
            />
        ),
        announcements: (
            <Announcements
                addToast={addToast}
                onDataChanged={handleDataChanged}
                endpoints={TECHNICIAN_ENDPOINTS}
                readOnly={true}
            />
        ),
    });

    return (
        <RoleShell
            navItems={navItems}
            buildPageComponents={buildPageComponents}
            dashboardEndpoint={HEAD_TECHNICIAN_ENDPOINTS.dashboard}
            defaultPage="dashboard"
        />
    );
}
