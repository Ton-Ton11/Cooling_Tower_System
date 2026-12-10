import { useEffect, useRef, useState } from "react";
import { usePage, router } from "@inertiajs/react";
import Modal from "../Components/Modal";
import NotificationCenter from "../Components/NotificationCenter";
import MessagesPopover from "../Components/MessagesPopover";
import CalendarPopover from "../Components/CalendarPopover";
import { getInitials } from "../utils/superAdmin";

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
    chevron_left: "M15 18l-6-6 6-6",
    chevron_right: "M9 18l6-6-6-6",
    menu: "M3 6h18 M3 12h18 M3 18h18",
    search: "M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z",
    calendar:
        "M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z",
    bell: "M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9 M13.73 21a2 2 0 01-3.46 0",
    send: "M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z",
    check: "M5 13l4 4L19 7",
    plus: "M12 4v16m8-8H4",
};

function Topbar({ collapsed, isMobile = false, onToggleSidebar, onNavigate, addToast, onLogout }) {
    const { auth = {} } = usePage().props;
    const [liveUser, setLiveUser] = useState(auth.user || {});
    const [hideActiveStatus, setHideActiveStatus] = useState(
        Boolean(auth.user?.hide_active_status),
    );
    const [profileDropdownOpen, setProfileDropdownOpen] = useState(false);
    const profileDropdownRef = useRef(null);
    const [isDark, setIsDark] = useState(() => {
        if (typeof window !== "undefined") {
            return (
                document.documentElement.classList.contains("dark") ||
                localStorage.getItem("ct_theme") === "dark"
            );
        }
        return false;
    });

    useEffect(() => {
        if (isDark) {
            document.documentElement.classList.add("dark");
            document.documentElement.setAttribute("data-theme", "dark");
        } else {
            document.documentElement.classList.remove("dark");
            document.documentElement.setAttribute("data-theme", "light");
        }
    }, [isDark]);

    useEffect(() => {
        const handleClickOutside = (e) => {
            if (
                profileDropdownRef.current &&
                !profileDropdownRef.current.contains(e.target)
            ) {
                setProfileDropdownOpen(false);
            }
        };
        const handleKeyDown = (e) => {
            if (e.key === "Escape") setProfileDropdownOpen(false);
        };
        if (profileDropdownOpen) {
            document.addEventListener("mousedown", handleClickOutside);
            document.addEventListener("keydown", handleKeyDown);
        }
        return () => {
            document.removeEventListener("mousedown", handleClickOutside);
            document.removeEventListener("keydown", handleKeyDown);
        };
    }, [profileDropdownOpen]);

    // Real-time user presence heartbeat and status sync
    useEffect(() => {
        const sendHeartbeat = async () => {
            try {
                if (window.axios) {
                    await window.axios.post("/user/heartbeat");
                }
            } catch {
                // Ignore transient network errors during background heartbeat
            }
        };

        sendHeartbeat();
        const intervalId = setInterval(sendHeartbeat, 30000);

        const handleVisibilityChange = () => {
            if (document.visibilityState === "visible") {
                sendHeartbeat();
            }
        };

        const handlePresenceUpdated = (e) => {
            if (e?.detail && typeof e.detail.hide_active_status === "boolean") {
                setHideActiveStatus(e.detail.hide_active_status);
            }
        };

        document.addEventListener("visibilitychange", handleVisibilityChange);
        window.addEventListener("presence-updated", handlePresenceUpdated);

        return () => {
            clearInterval(intervalId);
            document.removeEventListener("visibilitychange", handleVisibilityChange);
            window.removeEventListener("presence-updated", handlePresenceUpdated);
        };
    }, []);

    const handleToggleActiveStatusVisibility = async () => {
        const next = !hideActiveStatus;
        setHideActiveStatus(next);
        try {
            const { data } = await window.axios.post(
                "/user/presence/toggle-visibility",
                { hide: next },
            );
            if (data?.success) {
                setHideActiveStatus(Boolean(data.hide_active_status));
                if (addToast) {
                    addToast(
                        data.hide_active_status
                            ? "Active status is now hidden from staff."
                            : "Active status is now visible to staff.",
                        "info",
                    );
                }
                window.dispatchEvent(
                    new CustomEvent("presence-updated", {
                        detail: { hide_active_status: Boolean(data.hide_active_status) },
                    }),
                );
            }
        } catch {
            setHideActiveStatus(!next);
            if (addToast) addToast("Failed to toggle status visibility.", "error");
        }
    };

    const handleToggleDarkMode = () => {
        const nextDark = !isDark;
        setIsDark(nextDark);
        if (nextDark) {
            document.documentElement.classList.add("dark");
            document.documentElement.setAttribute("data-theme", "dark");
            localStorage.setItem("ct_theme", "dark");
            if (addToast) addToast("Dark mode enabled", "info");
        } else {
            document.documentElement.classList.remove("dark");
            document.documentElement.setAttribute("data-theme", "light");
            localStorage.setItem("ct_theme", "light");
            if (addToast) addToast("Light mode enabled", "info");
        }
    };

    const handleProfileClick = () => {
        setProfileDropdownOpen(false);
        if (onNavigate) onNavigate("profile");
    };

    const handleLogoutClick = () => {
        setProfileDropdownOpen(false);
        if (onLogout) {
            onLogout();
        } else {
            router.post("/logout", {}, { preserveScroll: true });
        }
    };

    useEffect(() => {
        setLiveUser(auth.user || {});
    }, [auth.user]);

    useEffect(() => {
        const handleProfileUpdate = (e) => {
            if (e.detail) {
                setLiveUser((prev) => ({ ...prev, ...e.detail }));
            }
        };
        window.addEventListener("profile-updated", handleProfileUpdate);
        return () => window.removeEventListener("profile-updated", handleProfileUpdate);
    }, []);

    const user = liveUser || {};
    const profilePhotoUrl = user.profile_photo_url || null;
    const isHeadTech =
        Boolean(auth.isHeadTechnician) ||
        Boolean(user.is_head_technician) ||
        Number(user.role_id) === 7 ||
        String(auth.role_name || "").toLowerCase().includes("head");
    const isLeaderOrAdmin = isHeadTech || [1, 2].includes(Number(user.role_id));
    const isManagerOrAdmin = [1, 2].includes(Number(user.role_id));
    const roleLabel = isHeadTech
        ? "Head Technician"
        : auth.role_name || (Number(user.role_id) === 6 ? "Customer" : "Staff");
    const isCustomer =
        !isHeadTech &&
        ![1, 2, 3, 4, 5, 7].includes(Number(user.role_id)) &&
        (Number(user.role_id) === 6 ||
            String(roleLabel).toLowerCase().includes("customer"));
    const isBusinessCustomer =
        isCustomer &&
        (Boolean(user.is_business_account) || user.account_type === "business") &&
        Boolean(String(user.company_name || "").trim());
    const displayName = isBusinessCustomer
        ? String(user.company_name).trim()
        : [user.given_name, user.last_name].filter(Boolean).join(" ") ||
          user.name ||
          user.email ||
          "User";
    const initials = getInitials(displayName);

    // Active popover: null | "messages" | "notifications" | "calendar"
    const [openPanel, setOpenPanel] = useState(null);
    const [widgetData, setWidgetData] = useState({
        notifications: [],
        unread_notifications_count: 0,
        messages: [],
        unread_messages_count: 0,
        staff_recipients: [],
        calendar_events: [],
    });
    const [loadingWidgets, setLoadingWidgets] = useState(false);

    // Compose Message State (Employees only)
    const [composing, setComposing] = useState(false);
    const [sendingMsg, setSendingMsg] = useState(false);
    const [clearingMessages, setClearingMessages] = useState(false);
    const [msgForm, setMsgForm] = useState({
        recipient_id: "",
        subject: "",
        body: "",
    });

    // Calendar State (Employees only)
    const todayStr = new Date().toISOString().slice(0, 10);
    const [calMonth, setCalMonth] = useState(() => {
        const d = new Date();
        return new Date(d.getFullYear(), d.getMonth(), 1);
    });
    const [selectedDate, setSelectedDate] = useState(null); // null = show all upcoming
    const [disableDateReason, setDisableDateReason] = useState("");
    const [submittingDisable, setSubmittingDisable] = useState(false);
    const [confirmDisableModal, setConfirmDisableModal] = useState(false);
    const [confirmUndoModal, setConfirmUndoModal] = useState(null); // null or existingDisabledEvent

    const dropdownRef = useRef(null);

    const fetchWidgets = async () => {
        try {
            setLoadingWidgets(true);
            const { data } = await window.axios.get("/topbar/widgets");
            setWidgetData({
                notifications: data.notifications || [],
                unread_notifications_count: data.unread_notifications_count || 0,
                messages: data.messages || [],
                unread_messages_count: data.unread_messages_count || 0,
                staff_recipients: data.staff_recipients || [],
                calendar_events: data.calendar_events || [],
            });
        } catch {
            // Silently ignore if unauthenticated
        } finally {
            setLoadingWidgets(false);
        }
    };

    useEffect(() => {
        fetchWidgets();
        const timer = setInterval(fetchWidgets, 45000);
        const handleRefresh = () => {
            fetchWidgets();
        };
        window.addEventListener("topbar-widgets-refresh", handleRefresh);
        return () => {
            clearInterval(timer);
            window.removeEventListener("topbar-widgets-refresh", handleRefresh);
        };
    }, []);

    // Close popover when clicking outside
    useEffect(() => {
        const handleClickOutside = (e) => {
            if (dropdownRef.current && !dropdownRef.current.contains(e.target)) {
                setOpenPanel(null);
            }
        };
        document.addEventListener("mousedown", handleClickOutside);
        return () => document.removeEventListener("mousedown", handleClickOutside);
    }, []);

    const handleTogglePanel = async (panel) => {
        const next = openPanel === panel ? null : panel;
        setOpenPanel(next);

        if (next === "messages" && widgetData.unread_messages_count > 0) {
            try {
                await window.axios.post("/topbar/messages/mark-read");
                setWidgetData((prev) => ({
                    ...prev,
                    unread_messages_count: 0,
                    messages: prev.messages.map((m) => ({ ...m, unread: false })),
                }));
            } catch {
                // ignore
            }
        }
    };

    const handleMarkOneNotificationRead = async (id) => {
        setWidgetData((prev) => {
            const updated = prev.notifications.map((n) =>
                n.id === id ? { ...n, unread: false } : n,
            );
            return {
                ...prev,
                notifications: updated,
                unread_notifications_count: updated.filter((n) => n.unread).length,
            };
        });
        try {
            await window.axios.post("/topbar/notifications/mark-one-read", { id });
        } catch {
            // ignore transient failure
        }
    };

    const handleMarkAllNotificationsRead = async () => {
        setWidgetData((prev) => ({
            ...prev,
            unread_notifications_count: 0,
            notifications: prev.notifications.map((n) => ({ ...n, unread: false })),
        }));
        try {
            await window.axios.post("/topbar/notifications/mark-read");
            if (addToast) addToast("All notifications marked as read.", "success");
        } catch {
            if (addToast) addToast("Failed to mark notifications as read.", "error");
        }
    };

    const handleDeleteNotification = async (id) => {
        setWidgetData((prev) => {
            const updated = prev.notifications.filter((n) => n.id !== id);
            return {
                ...prev,
                notifications: updated,
                unread_notifications_count: updated.filter((n) => n.unread).length,
            };
        });
        try {
            await window.axios.post("/topbar/notifications/delete", { id });
            if (addToast) addToast("Notification removed.", "success");
        } catch {
            if (addToast) addToast("Failed to remove notification.", "error");
            fetchWidgets();
        }
    };

    const handleSendReminder = async () => {
        try {
            const res = await window.axios.post("/forecasting/evaluate-reminders");
            if (addToast) {
                addToast(res.data?.message || "Reminder scan completed.", "success");
            }
            fetchWidgets();
        } catch (err) {
            if (addToast) {
                addToast(
                    err?.response?.data?.message || "Failed to run reminder scan.",
                    "error",
                );
            }
        }
    };

    const handleSendMessage = async (e) => {
        e.preventDefault();
        if (!msgForm.body.trim()) return;

        try {
            setSendingMsg(true);
            const { data } = await window.axios.post("/topbar/messages", {
                recipient_id: msgForm.recipient_id ? Number(msgForm.recipient_id) : null,
                subject: msgForm.subject,
                body: msgForm.body,
            });
            setWidgetData((prev) => ({
                ...prev,
                messages: data.messages || prev.messages,
                unread_messages_count: data.unread_messages_count || 0,
            }));
            setMsgForm({ recipient_id: "", subject: "", body: "" });
            setComposing(false);
            if (addToast) addToast("Message sent to staff inbox.", "success");
        } catch (err) {
            if (addToast) addToast(err?.response?.data?.message || "Failed to send message.", "error");
        } finally {
            setSendingMsg(false);
        }
    };

    const handleClearMessages = async () => {
        if (clearingMessages || widgetData.messages.length === 0) return;

        try {
            setClearingMessages(true);
            await window.axios.post("/topbar/messages/clear");
            setWidgetData((prev) => ({
                ...prev,
                messages: [],
                unread_messages_count: 0,
            }));
            if (addToast) addToast("Messages inbox cleared.", "success");
        } catch (err) {
            if (addToast) {
                addToast(err?.response?.data?.message || "Failed to clear inbox.", "error");
            }
        } finally {
            setClearingMessages(false);
        }
    };

    const handleToggleDisableDate = async (targetDateYmd, existingDisabledEvent = null) => {
        if (!isManagerOrAdmin || !targetDateYmd) return;

        if (existingDisabledEvent) {
            setConfirmUndoModal({ date: targetDateYmd, event: existingDisabledEvent });
            return;
        }

        // Validate reason is required before opening confirmation
        const trimmed = disableDateReason.trim();
        if (!trimmed) {
            if (addToast) addToast("Please provide a reason to disable this date.", "error");
            return;
        }

        const dateObj = new Date(targetDateYmd);
        if (dateObj.getDay() === 0) {
            if (addToast) addToast("Sundays are already system-wide worker rest days.", "error");
            return;
        }

        if (targetDateYmd < todayStr) {
            if (addToast) addToast("Cannot disable past dates.", "error");
            return;
        }

        const hasBookings = (widgetData.calendar_events || []).some(
            (ev) => ev.date === targetDateYmd && (ev.type === "Booking" || ev.type === "Squad Dispatch")
        );
        if (hasBookings) {
            if (addToast) addToast("Cannot disable this date because active bookings already exist on it.", "error");
            return;
        }

        setConfirmDisableModal(true);
    };

    const executeDisableDate = async () => {
        if (!selectedDate || !disableDateReason.trim()) return;
        setSubmittingDisable(true);
        try {
            const rolePrefix = Number(user.role_id) === 1 ? "/super-admin" : "/manager";
            await window.axios.post(`${rolePrefix}/disabled-dates`, {
                disabled_date: selectedDate,
                reason: disableDateReason.trim(),
            });
            if (addToast) addToast("Booking date disabled for customers.");
            setDisableDateReason("");
            setConfirmDisableModal(false);
            await fetchWidgets();
        } catch (err) {
            if (addToast) {
                addToast(err?.response?.data?.message || "Failed to disable date.", "error");
            }
        } finally {
            setSubmittingDisable(false);
        }
    };

    const executeUndoDisable = async () => {
        if (!confirmUndoModal?.event) return;
        setSubmittingDisable(true);
        try {
            const rolePrefix = Number(user.role_id) === 1 ? "/super-admin" : "/manager";
            await window.axios.delete(`${rolePrefix}/disabled-dates/${confirmUndoModal.event.disabled_date_id}`);
            if (addToast) addToast("Booking date re-enabled successfully.");
            setConfirmUndoModal(null);
            await fetchWidgets();
        } catch (err) {
            if (addToast) {
                addToast(err?.response?.data?.message || "Failed to re-enable date.", "error");
            }
        } finally {
            setSubmittingDisable(false);
        }
    };

    // Build calendar days for the current calMonth
    const buildCalendarDays = () => {
        const year = calMonth.getFullYear();
        const month = calMonth.getMonth();
        const firstDayOfWeek = new Date(year, month, 1).getDay();
        const daysInMonth = new Date(year, month + 1, 0).getDate();

        const cells = [];
        for (let i = 0; i < firstDayOfWeek; i++) {
            cells.push(null);
        }
        for (let day = 1; day <= daysInMonth; day++) {
            const iso = `${year}-${String(month + 1).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
            const dayEvents = (widgetData.calendar_events || []).filter((ev) => ev.date === iso);
            cells.push({ day, iso, events: dayEvents });
        }
        return cells;
    };

    const calendarCells = !isCustomer ? buildCalendarDays() : [];
    const filteredCalendarEvents = selectedDate
        ? (widgetData.calendar_events || []).filter((ev) => ev.date === selectedDate)
        : (widgetData.calendar_events || []).slice(0, 8);

    const badgeColorMap = {
        rose: "bg-red-50 text-red-700 border-red-200",
        amber: "bg-amber-50 text-amber-800 border-amber-200",
        indigo: "bg-[#EAF2FF] text-[#2563EB] border-[#C7DDFD]",
        emerald: "bg-green-50 text-green-700 border-green-200",
        blue: "bg-[#EAF2FF] text-[#2563EB] border-[#C7DDFD]",
    };

    return (
        <header
            className="topbar-header"
            style={{
                background: "#FFFFFF",
                borderBottom: "1px solid #E2E8F0",
                padding: isMobile ? "0 14px" : "0 24px",
                minHeight: 64,
                display: "flex",
                alignItems: "center",
                gap: 14,
                flexShrink: 0,
                zIndex: 30,
                position: "relative",
            }}
        >
            <button
                onClick={onToggleSidebar}
                aria-label="Toggle sidebar"
                style={{
                    width: 36,
                    height: 36,
                    borderRadius: 8,
                    border: "1px solid #E2E8F0",
                    background: "#FFFFFF",
                    cursor: "pointer",
                    display: "flex",
                    alignItems: "center",
                    justifyContent: "center",
                    color: "#64748B",
                    flexShrink: 0,
                    transition: "all 0.15s ease",
                }}
                onMouseEnter={(e) => {
                    e.currentTarget.style.background = "#F4F7FB";
                    e.currentTarget.style.color = "#172B4D";
                }}
                onMouseLeave={(e) => {
                    e.currentTarget.style.background = "#FFFFFF";
                    e.currentTarget.style.color = "#64748B";
                }}
            >
                <Icon
                    d={isMobile ? ic.menu : collapsed ? ic.chevron_right : ic.chevron_left}
                    size={16}
                />
            </button>

            {!isMobile && (
                <div style={{ display: "flex", alignItems: "center", gap: 8, marginRight: 8 }}>
                    <span style={{ fontSize: 15, fontWeight: 700, color: "#172B4D", letterSpacing: "-0.01em", whiteSpace: "nowrap" }}>
                        Cooling Tower System
                    </span>
                </div>
            )}

            {!isMobile && (
                <div style={{ position: "relative", flex: 1, maxWidth: 380, margin: "0 auto" }}>
                    <span
                        style={{
                            position: "absolute",
                            left: 13,
                            top: "50%",
                            transform: "translateY(-50%)",
                            color: "#64748B",
                            display: "flex",
                            pointerEvents: "none",
                        }}
                    >
                        <Icon d={ic.search} size={15} />
                    </span>
                    <input
                        type="text"
                        placeholder="Search services, bookings..."
                        onKeyDown={(e) => {
                            if (e.key === "Enter" && onNavigate) {
                                onNavigate("bookings");
                            }
                        }}
                        style={{
                            width: "100%",
                            paddingLeft: 38,
                            paddingRight: 16,
                            paddingTop: 8,
                            paddingBottom: 8,
                            background: "#F4F7FB",
                            border: "1px solid #E2E8F0",
                            borderRadius: 8,
                            fontSize: 13.5,
                            color: "#172B4D",
                            outline: "none",
                            fontFamily: "inherit",
                            transition: "border-color 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease",
                        }}
                        onFocus={(e) => {
                            e.currentTarget.style.borderColor = "#2563EB";
                            e.currentTarget.style.background = "#FFFFFF";
                            e.currentTarget.style.boxShadow = "0 0 0 3px rgba(37,99,235,0.12)";
                        }}
                        onBlur={(e) => {
                            e.currentTarget.style.borderColor = "#E2E8F0";
                            e.currentTarget.style.background = "#F4F7FB";
                            e.currentTarget.style.boxShadow = "none";
                        }}
                    />
                </div>
            )}

            {/* Right Action Icons + User Profile */}
            <div
                ref={dropdownRef}
                style={{
                    display: "flex",
                    alignItems: "center",
                    gap: isMobile ? 8 : 10,
                    marginLeft: "auto",
                    position: "relative",
                }}
            >
                {/* 1. ENVELOPE (MESSAGES) - EMPLOYEES ONLY */}
                {!isCustomer && (
                    <div style={{ position: "relative" }}>
                        <button
                            type="button"
                            onClick={() => handleTogglePanel("messages")}
                            title="Staff Messages & Dispatch Inbox"
                            style={{
                                width: 36,
                                height: 36,
                                borderRadius: "50%",
                                border: openPanel === "messages" ? "1px solid #BFDBFE" : "none",
                                background: openPanel === "messages" ? "#EFF6FF" : "transparent",
                                cursor: "pointer",
                                display: "flex",
                                alignItems: "center",
                                justifyContent: "center",
                                color: openPanel === "messages" ? "#2563EB" : "#64748B",
                                transition: "all 0.15s",
                            }}
                        >
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z" />
                                <polyline points="22,6 12,13 2,6" />
                            </svg>
                        </button>
                        {widgetData.unread_messages_count > 0 && (
                            <span
                                style={{
                                    position: "absolute",
                                    top: -2,
                                    right: -2,
                                    background: "#0284C7",
                                    color: "#fff",
                                    fontSize: 10,
                                    fontWeight: 700,
                                    minWidth: 18,
                                    height: 18,
                                    borderRadius: 999,
                                    display: "flex",
                                    alignItems: "center",
                                    justifyContent: "center",
                                    padding: "0 4px",
                                    border: "2px solid #fff",
                                    pointerEvents: "none",
                                }}
                            >
                                {widgetData.unread_messages_count > 99 ? "99+" : widgetData.unread_messages_count}
                            </span>
                        )}
                    </div>
                )}

                {/* 2. BELL (NOTIFICATIONS) - ALL USERS (EMPLOYEES + CUSTOMERS) */}
                <div style={{ position: "relative" }}>
                    <button
                        type="button"
                        onClick={() => handleTogglePanel("notifications")}
                        title="Notifications"
                        style={{
                            width: 36,
                            height: 36,
                            borderRadius: "50%",
                            border: openPanel === "notifications" ? "1px solid #BFDBFE" : "none",
                            background: openPanel === "notifications" ? "#EFF6FF" : "transparent",
                            cursor: "pointer",
                            display: "flex",
                            alignItems: "center",
                            justifyContent: "center",
                            color: openPanel === "notifications" ? "#2563EB" : "#64748B",
                            transition: "all 0.15s",
                        }}
                    >
                        <Icon d={ic.bell} size={18} />
                    </button>
                    {widgetData.unread_notifications_count > 0 && (
                        <span
                            style={{
                                position: "absolute",
                                top: -2,
                                right: -2,
                                background: "#EF4444",
                                color: "#fff",
                                fontSize: 10,
                                fontWeight: 700,
                                minWidth: 18,
                                height: 18,
                                borderRadius: 999,
                                display: "flex",
                                alignItems: "center",
                                justifyContent: "center",
                                padding: "0 4px",
                                border: "2px solid #fff",
                                pointerEvents: "none",
                            }}
                        >
                            {widgetData.unread_notifications_count > 99 ? "99+" : widgetData.unread_notifications_count}
                        </span>
                    )}
                </div>

                {/* 3. CALENDAR (SCHEDULE & FORECAST CALENDAR) - EMPLOYEES ONLY */}
                {!isCustomer && (
                    <div style={{ position: "relative" }}>
                        <button
                            type="button"
                            onClick={() => handleTogglePanel("calendar")}
                            title="Team Schedule"
                            style={{
                                width: 36,
                                height: 36,
                                borderRadius: "50%",
                                border: openPanel === "calendar" ? "1px solid #BFDBFE" : "none",
                                background: openPanel === "calendar" ? "#EFF6FF" : "transparent",
                                cursor: "pointer",
                                display: "flex",
                                alignItems: "center",
                                justifyContent: "center",
                                color: openPanel === "calendar" ? "#2563EB" : "#64748B",
                                transition: "all 0.15s",
                            }}
                        >
                            <Icon d={ic.calendar} size={18} />
                        </button>
                        {widgetData.calendar_events?.length > 0 && (
                            <span
                                style={{
                                    position: "absolute",
                                    bottom: 2,
                                    right: 2,
                                    width: 8,
                                    height: 8,
                                    background: "#2563EB",
                                    borderRadius: "50%",
                                    border: "1.5px solid #fff",
                                    pointerEvents: "none",
                                }}
                            />
                        )}
                    </div>
                )}

                {/* ══════════════════════════════════════════════════════════════
                    POPOVER 1: EMPLOYEE MESSAGES (ENVELOPE)
                ══════════════════════════════════════════════════════════════ */}
                {!isCustomer && openPanel === "messages" && (
                    <MessagesPopover
                        roleId={user.role_id}
                        messages={widgetData.messages}
                        staffRecipients={widgetData.staff_recipients}
                        composing={composing}
                        setComposing={setComposing}
                        sendingMsg={sendingMsg}
                        clearingMessages={clearingMessages}
                        msgForm={msgForm}
                        setMsgForm={setMsgForm}
                        onSendMessage={handleSendMessage}
                        onClearMessages={handleClearMessages}
                    />
                )}

                {/* ══════════════════════════════════════════════════════════════
                    POPOVER 2: NOTIFICATIONS (BELL) - ALL USERS
                ══════════════════════════════════════════════════════════════ */}
                {openPanel === "notifications" && (
                    <NotificationCenter
                        notifications={widgetData.notifications}
                        unreadCount={widgetData.unread_notifications_count}
                        loading={loadingWidgets}
                        isLeaderOrAdmin={isLeaderOrAdmin}
                        onRefresh={fetchWidgets}
                        onSendReminder={handleSendReminder}
                        onMarkAsRead={handleMarkOneNotificationRead}
                        onMarkAllAsRead={handleMarkAllNotificationsRead}
                        onDeleteNotification={handleDeleteNotification}
                        onClickNotification={(n) => {
                            if (n.target_page === "open_support_chat") {
                                window.dispatchEvent(
                                    new CustomEvent("open-customer-support-chat"),
                                );
                            } else if (onNavigate && n.target_page) {
                                onNavigate(n.target_page);
                            }
                            setOpenPanel(null);
                        }}
                    />
                )}

                {/* ══════════════════════════════════════════════════════════════
                    POPOVER 3: SCHEDULE & REMINDERS CALENDAR - EMPLOYEES ONLY
                ══════════════════════════════════════════════════════════════ */}
                {!isCustomer && openPanel === "calendar" && (
                    <CalendarPopover
                        roleId={user.role_id}
                        calMonth={calMonth}
                        setCalMonth={setCalMonth}
                        calendarCells={calendarCells}
                        selectedDate={selectedDate}
                        setSelectedDate={setSelectedDate}
                        todayStr={todayStr}
                        calendarEvents={widgetData.calendar_events}
                        filteredCalendarEvents={filteredCalendarEvents}
                        isManagerOrAdmin={isManagerOrAdmin}
                        disableDateReason={disableDateReason}
                        setDisableDateReason={setDisableDateReason}
                        submittingDisable={submittingDisable}
                        onToggleDisableDate={handleToggleDisableDate}
                        onNavigate={onNavigate}
                        onClose={() => setOpenPanel(null)}
                    />
                )}

                <div
                    style={{
                        width: 1,
                        height: 24,
                        background: "#E2E8F0",
                        margin: "0 4px",
                    }}
                />

                {/* User Profile Container with Dropdown matching Image 1 */}
                <div ref={profileDropdownRef} style={{ position: "relative" }}>
                    <button
                        type="button"
                        onClick={() => setProfileDropdownOpen((prev) => !prev)}
                        title="User menu"
                        style={{
                            display: "flex",
                            alignItems: "center",
                            gap: 12,
                            background: "transparent",
                            border: "1px solid transparent",
                            borderRadius: 14,
                            padding: "4px 8px",
                            cursor: "pointer",
                            transition: "all 0.15s",
                        }}
                        onMouseEnter={(e) => {
                            e.currentTarget.style.background = isDark ? "rgba(255,255,255,0.06)" : "#F8FAFC";
                            e.currentTarget.style.borderColor = isDark ? "#334155" : "#E2E8F0";
                        }}
                        onMouseLeave={(e) => {
                            e.currentTarget.style.background = "transparent";
                            e.currentTarget.style.borderColor = "transparent";
                        }}
                    >
                        {!isMobile && (
                            <div style={{ textAlign: "right" }}>
                                <p
                                    style={{
                                        fontSize: 13.5,
                                        fontWeight: 600,
                                        color: isDark ? "#F8FAFC" : "#172B4D",
                                        lineHeight: 1.2,
                                        margin: 0,
                                        whiteSpace: "nowrap",
                                    }}
                                >
                                    {displayName}
                                </p>
                            </div>
                        )}
                        <div style={{ position: "relative" }}>
                            {profilePhotoUrl ? (
                                <img
                                    src={profilePhotoUrl}
                                    alt={displayName}
                                    onError={() =>
                                        setLiveUser((prev) => ({
                                            ...prev,
                                            profile_photo_url: null,
                                        }))
                                    }
                                    style={{
                                        width: 36,
                                        height: 36,
                                        borderRadius: "50%",
                                        objectFit: "cover",
                                        border: "1.5px solid #E2E8F0",
                                        flexShrink: 0,
                                    }}
                                />
                            ) : (
                                <div
                                    style={{
                                        width: 36,
                                        height: 36,
                                        borderRadius: "50%",
                                        background: "#2563EB",
                                        display: "flex",
                                        alignItems: "center",
                                        justifyContent: "center",
                                        color: "#FFFFFF",
                                        fontSize: 13,
                                        fontWeight: 700,
                                        flexShrink: 0,
                                    }}
                                >
                                    {initials}
                                </div>
                            )}
                            {/* Chevron down circle badge matching Image 1 */}
                            <span
                                className="profile-dropdown-badge"
                                style={{
                                    position: "absolute",
                                    bottom: -2,
                                    right: -2,
                                    width: 18,
                                    height: 18,
                                    background: "#ffffff",
                                    borderRadius: "50%",
                                    display: "flex",
                                    alignItems: "center",
                                    justifyContent: "center",
                                    boxShadow: "0 2px 6px rgba(0,0,0,0.18)",
                                    border: "1.5px solid #ffffff",
                                    color: "#0F172A",
                                    transition: "transform 0.2s ease",
                                    transform: profileDropdownOpen ? "rotate(180deg)" : "rotate(0deg)",
                                }}
                            >
                                <svg
                                    width="10"
                                    height="10"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="3"
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                >
                                    <polyline points="6 9 12 15 18 9" />
                                </svg>
                            </span>
                        </div>
                    </button>

                    {/* Dropdown Menu matching Image 1 */}
                    {profileDropdownOpen && (
                        <div
                            className="profile-dropdown"
                            style={{
                                position: "absolute",
                                top: "calc(100% + 8px)",
                                right: 0,
                                width: 200,
                                background: "#ffffff",
                                borderRadius: 16,
                                padding: "8px 6px",
                                boxShadow: "0 14px 35px -4px rgba(15, 23, 42, 0.16), 0 4px 14px -2px rgba(15, 23, 42, 0.08)",
                                border: "1px solid rgba(226, 232, 240, 0.85)",
                                zIndex: 100,
                                display: "flex",
                                flexDirection: "column",
                                gap: 2,
                            }}
                        >
                            <button
                                type="button"
                                className="profile-dropdown-item"
                                onClick={handleToggleDarkMode}
                                style={{
                                    display: "flex",
                                    alignItems: "center",
                                    justifyContent: "space-between",
                                    width: "100%",
                                    padding: "10px 14px",
                                    fontSize: 14,
                                    fontWeight: 500,
                                    color: "#0F172A",
                                    background: "transparent",
                                    border: "none",
                                    borderRadius: 10,
                                    cursor: "pointer",
                                    textAlign: "left",
                                    transition: "background 0.15s ease",
                                }}
                                onMouseEnter={(e) => {
                                    e.currentTarget.style.background = isDark ? "#1e293b" : "#F8FAFC";
                                }}
                                onMouseLeave={(e) => {
                                    e.currentTarget.style.background = "transparent";
                                }}
                            >
                                <span>Dark mode</span>
                                <span style={{ fontSize: 11, fontWeight: 700, color: isDark ? "#60A5FA" : "#94A3B8" }}>
                                    {isDark ? "On" : "Off"}
                                </span>
                            </button>

                            {Number(liveUser.role_id) === 1 && (
                                <button
                                    type="button"
                                    className="profile-dropdown-item"
                                    onClick={handleToggleActiveStatusVisibility}
                                    style={{
                                        display: "flex",
                                        alignItems: "center",
                                        justifyContent: "space-between",
                                        width: "100%",
                                        padding: "10px 14px",
                                        fontSize: 14,
                                        fontWeight: 500,
                                        color: "#0F172A",
                                        background: "transparent",
                                        border: "none",
                                        borderRadius: 10,
                                        cursor: "pointer",
                                        textAlign: "left",
                                        transition: "background 0.15s ease",
                                    }}
                                    onMouseEnter={(e) => {
                                        e.currentTarget.style.background = isDark ? "#1e293b" : "#F8FAFC";
                                    }}
                                    onMouseLeave={(e) => {
                                        e.currentTarget.style.background = "transparent";
                                    }}
                                    title={
                                        hideActiveStatus
                                            ? "Your active status is currently hidden from employee users"
                                            : "Your active status is currently visible to employee users"
                                    }
                                >
                                    <span>Online Status</span>
                                    <span
                                        style={{
                                            fontSize: 11,
                                            fontWeight: 700,
                                            color: hideActiveStatus ? "#F59E0B" : "#10B981",
                                        }}
                                    >
                                        {hideActiveStatus ? "Hidden" : "Visible"}
                                    </span>
                                </button>
                            )}

                            <button
                                type="button"
                                className="profile-dropdown-item"
                                onClick={handleProfileClick}
                                style={{
                                    display: "flex",
                                    alignItems: "center",
                                    width: "100%",
                                    padding: "10px 14px",
                                    fontSize: 14,
                                    fontWeight: 500,
                                    color: "#0F172A",
                                    background: "transparent",
                                    border: "none",
                                    borderRadius: 10,
                                    cursor: "pointer",
                                    textAlign: "left",
                                    transition: "background 0.15s ease",
                                }}
                                onMouseEnter={(e) => {
                                    e.currentTarget.style.background = isDark ? "#1e293b" : "#F8FAFC";
                                }}
                                onMouseLeave={(e) => {
                                    e.currentTarget.style.background = "transparent";
                                }}
                            >
                                <span>Profile</span>
                            </button>

                            <div
                                style={{
                                    height: 1,
                                    background: isDark ? "#334155" : "#F1F5F9",
                                    margin: "4px 6px",
                                }}
                            />

                            <button
                                type="button"
                                className="profile-dropdown-item"
                                onClick={handleLogoutClick}
                                style={{
                                    display: "flex",
                                    alignItems: "center",
                                    width: "100%",
                                    padding: "10px 14px",
                                    fontSize: 14,
                                    fontWeight: 500,
                                    color: "#EF4444",
                                    background: "transparent",
                                    border: "none",
                                    borderRadius: 10,
                                    cursor: "pointer",
                                    textAlign: "left",
                                    transition: "background 0.15s ease",
                                }}
                                onMouseEnter={(e) => {
                                    e.currentTarget.style.background = isDark ? "rgba(239, 68, 68, 0.15)" : "#FEF2F2";
                                }}
                                onMouseLeave={(e) => {
                                    e.currentTarget.style.background = "transparent";
                                }}
                            >
                                <span>Log out</span>
                            </button>
                        </div>
                    )}
                </div>
            </div>

            {/* Confirmation Modal: Disable Date */}
            <Modal
                show={confirmDisableModal}
                onClose={() => !submittingDisable && setConfirmDisableModal(false)}
                maxWidth="sm"
            >
                <div className="p-5 space-y-4">
                    <div className="flex items-center gap-3">
                        <div className="w-9 h-9 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                            <svg className="w-5 h-5 stroke-[2]" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <circle cx="12" cy="12" r="10" />
                                <line x1="12" y1="8" x2="12" y2="12" />
                                <line x1="12" y1="16" x2="12.01" y2="16" />
                            </svg>
                        </div>
                        <div>
                            <h3 className="text-sm font-bold text-slate-900">Confirm Disable Date</h3>
                            <p className="text-xs text-slate-500">Prevent customers from booking on this day</p>
                        </div>
                    </div>

                    <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1">
                        <div className="flex justify-between">
                            <span className="text-slate-500 font-medium">Date:</span>
                            <span className="font-bold text-slate-800">{selectedDate}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-slate-500 font-medium">Reason:</span>
                            <span className="font-bold text-rose-700">{disableDateReason.trim()}</span>
                        </div>
                    </div>

                    <p className="text-[11px] text-slate-500 leading-relaxed">
                        This date will be marked as <b>Closed</b> on customer booking calendars and will reject any appointment submissions.
                    </p>

                    <div className="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            disabled={submittingDisable}
                            onClick={() => setConfirmDisableModal(false)}
                            className="px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-100 transition cursor-pointer"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            disabled={submittingDisable}
                            onClick={executeDisableDate}
                            className="px-4 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold transition cursor-pointer shadow-xs"
                        >
                            {submittingDisable ? "Disabling..." : "Confirm Disable"}
                        </button>
                    </div>
                </div>
            </Modal>

            {/* Confirmation Modal: Undo Disable */}
            <Modal
                show={Boolean(confirmUndoModal)}
                onClose={() => !submittingDisable && setConfirmUndoModal(null)}
                maxWidth="sm"
            >
                <div className="p-5 space-y-4">
                    <div className="flex items-center gap-3">
                        <div className="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                            <svg className="w-5 h-5 stroke-[2]" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path strokeLinecap="round" strokeLinejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3" />
                            </svg>
                        </div>
                        <div>
                            <h3 className="text-sm font-bold text-slate-900">Confirm Undo Disable</h3>
                            <p className="text-xs text-slate-500">Reopen date for customer bookings</p>
                        </div>
                    </div>

                    <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1">
                        <div className="flex justify-between">
                            <span className="text-slate-500 font-medium">Date:</span>
                            <span className="font-bold text-slate-800">{confirmUndoModal?.date}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-slate-500 font-medium">Current Status:</span>
                            <span className="font-bold text-amber-700">{confirmUndoModal?.event?.title || "Closed"}</span>
                        </div>
                    </div>

                    <p className="text-[11px] text-slate-500 leading-relaxed">
                        Are you sure you want to reopen <b>{confirmUndoModal?.date}</b>? Customers will be able to book service slots on this date again.
                    </p>

                    <div className="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            disabled={submittingDisable}
                            onClick={() => setConfirmUndoModal(null)}
                            className="px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-100 transition cursor-pointer"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            disabled={submittingDisable}
                            onClick={executeUndoDisable}
                            className="px-4 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition cursor-pointer shadow-xs"
                        >
                            {submittingDisable ? "Reopening..." : "Confirm Undo"}
                        </button>
                    </div>
                </div>
            </Modal>
        </header>
    );
}

export default Topbar;
