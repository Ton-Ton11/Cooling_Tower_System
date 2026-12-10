import { useMemo, useState } from "react";
import {
    AlertTriangle,
    BellOff,
    CalendarCheck,
    CalendarClock,
    Check,
    CheckCheck,
    Filter,
    Megaphone,
    MoreVertical,
    Package,
    Receipt,
    RefreshCw,
    Search,
    ShieldAlert,
    Trash2,
    User,
    Wrench,
    X,
} from "lucide-react";
import Modal from "./Modal";

const CATEGORY_CONFIG = {
    Appointments: {
        Icon: CalendarCheck,
        bg: "bg-blue-50",
        text: "text-blue-600",
        ring: "ring-blue-100",
    },
    "Service Jobs": {
        Icon: Wrench,
        bg: "bg-emerald-50",
        text: "text-emerald-600",
        ring: "ring-emerald-100",
    },
    "Tools and Inventory": {
        Icon: Package,
        bg: "bg-purple-50",
        text: "text-purple-600",
        ring: "ring-purple-100",
    },
    "Payments and Quotations": {
        Icon: Receipt,
        bg: "bg-orange-50",
        text: "text-orange-600",
        ring: "ring-orange-100",
    },
    Announcements: {
        Icon: Megaphone,
        bg: "bg-pink-50",
        text: "text-pink-600",
        ring: "ring-pink-100",
    },
    "Maintenance Reminders": {
        Icon: CalendarClock,
        bg: "bg-violet-50",
        text: "text-violet-600",
        ring: "ring-violet-100",
    },
    "Warranty Alerts": {
        Icon: ShieldAlert,
        bg: "bg-red-50",
        text: "text-red-600",
        ring: "ring-red-100",
    },
    "User Activities": {
        Icon: User,
        bg: "bg-sky-50",
        text: "text-sky-600",
        ring: "ring-sky-100",
    },
    "Important Alerts": {
        Icon: AlertTriangle,
        bg: "bg-red-50",
        text: "text-red-600",
        ring: "ring-red-100",
    },
};

const DATE_GROUP_ORDER = [
    "Today",
    "Yesterday",
    "Earlier This Week",
    "Previous Notifications",
];

const TABS = [
    { id: "all", label: "All" },
    { id: "unread", label: "Unread" },
    { id: "announcements", label: "Announcements" },
    { id: "reminders", label: "Reminders" },
];

function NotificationAvatar({ item }) {
    const [imgError, setImgError] = useState(false);

    if (item.is_user_generated) {
        if (item.sender_avatar_url && !imgError) {
            return (
                <img
                    src={item.sender_avatar_url}
                    alt={item.sender_name || "User"}
                    onError={() => setImgError(true)}
                    className="w-10 h-10 rounded-full object-cover border border-slate-200 flex-shrink-0"
                />
            );
        }

        return (
            <div className="w-10 h-10 rounded-full bg-[#10213F] text-white flex items-center justify-center text-xs font-bold flex-shrink-0">
                {item.sender_initials || "U"}
            </div>
        );
    }

    const cfg = CATEGORY_CONFIG[item.category] || CATEGORY_CONFIG["Important Alerts"];
    const IconComponent = cfg.Icon;

    return (
        <div
            className={`w-10 h-10 rounded-full ${cfg.bg} ${cfg.text} ring-1 ${cfg.ring} flex items-center justify-center flex-shrink-0`}
        >
            <IconComponent size={18} strokeWidth={2} />
        </div>
    );
}

export default function NotificationCenter({
    notifications = [],
    unreadCount = 0,
    loading = false,
    isLeaderOrAdmin = false,
    onRefresh,
    onSendReminder,
    onMarkAsRead,
    onMarkAllAsRead,
    onDeleteNotification,
    onClickNotification,
}) {
    const [activeTab, setActiveTab] = useState("all");
    const [searchQuery, setSearchQuery] = useState("");
    const [selectedCategory, setSelectedCategory] = useState("all");
    const [filterOpen, setFilterOpen] = useState(false);
    const [menuOpenId, setMenuOpenId] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);

    const availableCategories = useMemo(() => {
        const set = new Set();
        notifications.forEach((n) => {
            if (n.category) set.add(n.category);
        });
        return Array.from(set);
    }, [notifications]);

    const filteredNotifications = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();

        return notifications.filter((n) => {
            if (activeTab === "unread" && !n.unread) return false;
            if (activeTab === "announcements" && n.category !== "Announcements") return false;
            if (
                activeTab === "reminders" &&
                !n.is_reminder &&
                n.category !== "Maintenance Reminders" &&
                n.category !== "Warranty Alerts"
            ) {
                return false;
            }

            if (selectedCategory !== "all" && n.category !== selectedCategory) {
                return false;
            }

            if (q) {
                const hay = `${n.title || ""} ${n.message || ""} ${n.sender_name || ""} ${n.category || ""}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }

            return true;
        });
    }, [notifications, activeTab, selectedCategory, searchQuery]);

    const groupedNotifications = useMemo(() => {
        const groups = {};
        DATE_GROUP_ORDER.forEach((g) => {
            groups[g] = [];
        });

        filteredNotifications.forEach((n) => {
            const g = DATE_GROUP_ORDER.includes(n.date_group)
                ? n.date_group
                : "Previous Notifications";
            groups[g].push(n);
        });

        return DATE_GROUP_ORDER.map((label) => ({
            label,
            items: groups[label],
        })).filter((g) => g.items.length > 0);
    }, [filteredNotifications]);

    const confirmDelete = async () => {
        if (!deleteTarget || deleting) return;
        setDeleting(true);
        try {
            await onDeleteNotification?.(deleteTarget.id);
            setDeleteTarget(null);
        } finally {
            setDeleting(false);
        }
    };

    return (
        <div className="fixed left-3 right-3 top-14 sm:left-auto sm:absolute sm:right-0 sm:top-12 sm:w-[440px] bg-white rounded-xl shadow-xl border border-slate-200 overflow-hidden z-50">
            {/* Header */}
            <div className="bg-[#10213F] text-white px-4 pt-4 pb-3">
                <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0 flex items-center gap-2">
                        <h3 className="text-sm font-bold tracking-tight">
                            Notifications
                        </h3>
                        {unreadCount > 0 && (
                            <span className="px-2 py-0.5 rounded-full bg-blue-500/25 border border-blue-300/30 text-[10px] font-semibold text-blue-100">
                                {unreadCount} unread
                            </span>
                        )}
                    </div>

                    <div className="flex items-center gap-1.5 flex-shrink-0">
                        {isLeaderOrAdmin && (
                            <button
                                type="button"
                                onClick={onSendReminder}
                                title="Send maintenance and certification reminders"
                                className="px-2.5 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-[11px] font-semibold text-white transition"
                            >
                                Send Reminder
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={onRefresh}
                            title="Refresh notifications"
                            className="p-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white transition"
                        >
                            <RefreshCw
                                size={14}
                                className={loading ? "animate-spin" : ""}
                            />
                        </button>
                    </div>
                </div>

                {/* Search & Filter Row */}
                <div className="mt-3 flex items-center gap-2">
                    <div className="relative flex-1">
                        <Search
                            size={13}
                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-blue-200/70"
                        />
                        <input
                            type="text"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Search title, message, or sender..."
                            className="w-full pl-8 pr-7 py-1.5 rounded-lg bg-white/10 border border-white/15 text-xs text-white placeholder-blue-200/70 focus:outline-none focus:bg-white/15 focus:border-blue-300/50"
                        />
                        {searchQuery && (
                            <button
                                type="button"
                                onClick={() => setSearchQuery("")}
                                className="absolute right-2 top-1/2 -translate-y-1/2 text-blue-200/70 hover:text-white"
                            >
                                <X size={12} />
                            </button>
                        )}
                    </div>

                    <button
                        type="button"
                        onClick={() => setFilterOpen((v) => !v)}
                        className={`inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-medium border transition ${
                            selectedCategory !== "all" || filterOpen
                                ? "bg-blue-500/30 border-blue-300/40 text-white"
                                : "bg-white/10 border-white/15 text-blue-100 hover:bg-white/20"
                        }`}
                    >
                        <Filter size={12} />
                        <span>Filter</span>
                    </button>
                </div>

                {/* Category Filter Pills */}
                {filterOpen && (
                    <div className="mt-2 pt-2 border-t border-white/10 flex flex-wrap gap-1.5">
                        <button
                            type="button"
                            onClick={() => setSelectedCategory("all")}
                            className={`px-2 py-0.5 rounded-full text-[10px] font-medium transition ${
                                selectedCategory === "all"
                                    ? "bg-white text-[#10213F]"
                                    : "bg-white/10 text-blue-100 hover:bg-white/20"
                            }`}
                        >
                            All Categories
                        </button>
                        {availableCategories.map((cat) => (
                            <button
                                key={cat}
                                type="button"
                                onClick={() => setSelectedCategory(cat)}
                                className={`px-2 py-0.5 rounded-full text-[10px] font-medium transition ${
                                    selectedCategory === cat
                                        ? "bg-white text-[#10213F]"
                                        : "bg-white/10 text-blue-100 hover:bg-white/20"
                                }`}
                            >
                                {cat}
                            </button>
                        ))}
                    </div>
                )}
            </div>

            {/* Tabs & Mark All Read Bar */}
            <div className="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2 overflow-x-auto">
                <div className="flex items-center gap-1">
                    {TABS.map((tab) => {
                        const isActive = activeTab === tab.id;
                        return (
                            <button
                                key={tab.id}
                                type="button"
                                onClick={() => setActiveTab(tab.id)}
                                className={`px-2.5 py-1 rounded-md text-[11px] font-semibold whitespace-nowrap transition ${
                                    isActive
                                        ? "bg-[#10213F] text-white"
                                        : "text-slate-600 hover:bg-slate-200/70"
                                }`}
                            >
                                {tab.label}
                            </button>
                        );
                    })}
                </div>

                {unreadCount > 0 && (
                    <button
                        type="button"
                        onClick={onMarkAllAsRead}
                        className="inline-flex items-center gap-1 text-[11px] font-semibold text-blue-600 hover:text-blue-700 whitespace-nowrap px-1.5 py-1 rounded hover:bg-blue-50 transition"
                    >
                        <CheckCheck size={13} />
                        <span>Mark all as read</span>
                    </button>
                )}
            </div>

            {/* Notification List */}
            <div className="max-h-[420px] overflow-y-auto bg-white">
                {groupedNotifications.length === 0 ? (
                    <div className="py-12 px-6 text-center">
                        <div className="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                            <BellOff size={22} />
                        </div>
                        <p className="text-sm font-semibold text-slate-800">
                            You're all caught up!
                        </p>
                        <p className="text-xs text-slate-500 mt-1">
                            There are no notifications to show right now.
                        </p>
                    </div>
                ) : (
                    groupedNotifications.map((group) => (
                        <div key={group.label}>
                            <div className="px-4 py-1.5 bg-slate-50/90 border-y border-slate-100 text-[10px] font-bold uppercase tracking-wider text-slate-500 sticky top-0 z-10">
                                {group.label}
                            </div>
                            <div className="divide-y divide-slate-100">
                                {group.items.map((n) => (
                                    <div
                                        key={n.id}
                                        onClick={() => {
                                            setMenuOpenId(null);
                                            if (n.unread) {
                                                onMarkAsRead?.(n.id);
                                            }
                                            onClickNotification?.(n);
                                        }}
                                        className={`group relative px-4 py-3 flex items-start gap-3 cursor-pointer transition ${
                                            n.unread
                                                ? "bg-blue-50/35 hover:bg-blue-50/70"
                                                : "bg-white hover:bg-slate-50"
                                        }`}
                                    >
                                        {/* LEFT: Category Icon or Sender Avatar */}
                                        <NotificationAvatar item={n} />

                                        {/* CENTER: Title, Sender, Description, Timestamp & Category */}
                                        <div className="flex-1 min-w-0">
                                            <div className="flex items-center justify-between gap-2">
                                                <h4
                                                    className={`text-xs leading-snug truncate ${
                                                        n.unread
                                                            ? "font-bold text-slate-900"
                                                            : "font-semibold text-slate-700"
                                                    }`}
                                                >
                                                    {n.title}
                                                </h4>
                                            </div>

                                            {n.sender_name && (
                                                <p className="text-[11px] font-medium text-slate-700 mt-0.5">
                                                    {n.sender_name}
                                                    {n.sender_role && (
                                                        <span className="text-slate-400 font-normal">
                                                            {" "}
                                                            · {n.sender_role}
                                                        </span>
                                                    )}
                                                </p>
                                            )}

                                            <p className="text-xs text-slate-600 leading-relaxed mt-0.5 line-clamp-2">
                                                {n.message}
                                            </p>

                                            <div className="flex items-center gap-1.5 mt-1.5 text-[10px] text-slate-400">
                                                <span>{n.time_ago}</span>
                                                <span>•</span>
                                                <span className="font-medium text-slate-500">
                                                    {n.category}
                                                </span>
                                            </div>
                                        </div>

                                        {/* RIGHT: Unread Dot & Contextual Menu */}
                                        <div
                                            className="flex items-center gap-1 flex-shrink-0 pt-0.5"
                                            onClick={(e) => e.stopPropagation()}
                                        >
                                            {n.unread && (
                                                <span
                                                    title="Unread"
                                                    className="w-2 h-2 rounded-full bg-blue-600"
                                                />
                                            )}

                                            <div className="relative">
                                                <button
                                                    type="button"
                                                    aria-label="Notification actions"
                                                    onClick={() =>
                                                        setMenuOpenId(
                                                            menuOpenId === n.id
                                                                ? null
                                                                : n.id,
                                                        )
                                                    }
                                                    className="p-1 rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition"
                                                >
                                                    <MoreVertical size={14} />
                                                </button>

                                                {menuOpenId === n.id && (
                                                    <div className="absolute right-0 top-7 w-40 bg-white rounded-lg shadow-lg border border-slate-200 py-1 z-30">
                                                        {n.unread && (
                                                            <button
                                                                type="button"
                                                                onClick={() => {
                                                                    setMenuOpenId(null);
                                                                    onMarkAsRead?.(n.id);
                                                                }}
                                                                className="w-full px-3 py-1.5 text-left text-xs text-slate-700 hover:bg-slate-50 flex items-center gap-2"
                                                            >
                                                                <Check size={13} className="text-blue-600" />
                                                                <span>Mark as read</span>
                                                            </button>
                                                        )}
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setMenuOpenId(null);
                                                                setDeleteTarget(n);
                                                            }}
                                                            className="w-full px-3 py-1.5 text-left text-xs text-red-600 hover:bg-red-50 flex items-center gap-2"
                                                        >
                                                            <Trash2 size={13} />
                                                            <span>Delete</span>
                                                        </button>
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    ))
                )}
            </div>

            <Modal
                open={!!deleteTarget}
                title="Delete Notification?"
                message={`Remove "${deleteTarget?.title || "this notification"}" from your notification center?`}
                confirmLabel={deleting ? "Removing..." : "Delete"}
                confirmDisabled={deleting}
                variant="danger"
                onConfirm={confirmDelete}
                onCancel={() => !deleting && setDeleteTarget(null)}
            />
        </div>
    );
}
