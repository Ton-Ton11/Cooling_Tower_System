import React, { useCallback, useEffect, useMemo, useRef, useState } from "react";
import {
    Award,
    Calendar as CalendarIcon,
    ChevronLeft,
    ChevronRight,
    Clock,
    Pencil,
    RefreshCw,
    Search,
    Users,
    Wrench,
    X,
} from "lucide-react";
import {
    SUPER_ADMIN_ENDPOINTS,
    extractErrorMessage,
} from "../../utils/superAdmin";

const WEEKDAYS = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];

const LAYER_OPTIONS = [
    { id: "all", label: "All" },
    { id: "pms", label: "PMS" },
    { id: "availability", label: "Tech Availability" },
    { id: "certificates", label: "Certificates" },
];

const PMS_STYLES = {
    Overdue: { bg: "#FEF2F2", text: "#B91C1C", border: "#FECACA", dot: "#EF4444" },
    "Due Soon": { bg: "#FFFBEB", text: "#B45309", border: "#FDE68A", dot: "#F59E0B" },
    Upcoming: { bg: "#EFF6FF", text: "#1D4ED8", border: "#BFDBFE", dot: "#2563EB" },
};

const CERT_STYLES = {
    Expired: { bg: "#FEF2F2", text: "#B91C1C", border: "#FECACA" },
    Expiring: { bg: "#FFFBEB", text: "#B45309", border: "#FDE68A" },
    Active: { bg: "#ECFDF5", text: "#047857", border: "#A7F3D0" },
};

function getCurrentMonthKey() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    return `${y}-${m}`;
}

function shiftMonth(monthKey, delta) {
    const [y, m] = monthKey.split("-").map(Number);
    const d = new Date(y, m - 1 + delta, 1);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}`;
}

function formatReadableDate(dateStr) {
    if (!dateStr) return "";
    const [y, m, d] = dateStr.split("-").map(Number);
    const dt = new Date(y, m - 1, d);
    return dt.toLocaleDateString("en-US", {
        weekday: "short",
        month: "short",
        day: "numeric",
        year: "numeric",
    });
}

function getHighestPmsUrgency(pmsList = []) {
    if (pmsList.some((i) => i.status === "Overdue")) return "Overdue";
    if (pmsList.some((i) => i.status === "Due Soon")) return "Due Soon";
    return "Upcoming";
}

export default function CalendarSummary({
    endpoints = SUPER_ADMIN_ENDPOINTS,
    addToast,
}) {
    const [month, setMonth] = useState(getCurrentMonthKey);
    const [activeLayer, setActiveLayer] = useState("all");
    const [searchInput, setSearchInput] = useState("");
    const [search, setSearch] = useState("");

    const [calendarData, setCalendarData] = useState(null);
    const [selectedDate, setSelectedDate] = useState(null);
    const [loading, setLoading] = useState(true);
    const [refreshing, setRefreshing] = useState(false);

    // Edit PMS Date modal state
    const [editTarget, setEditTarget] = useState(null);
    const [editDateValue, setEditDateValue] = useState("");
    const [editNoteValue, setEditNoteValue] = useState("");
    const [savingEdit, setSavingEdit] = useState(false);

    const debounceRef = useRef(null);
    const dateJumpInputRef = useRef(null);

    useEffect(() => {
        clearTimeout(debounceRef.current);
        debounceRef.current = setTimeout(() => {
            setSearch(searchInput.trim());
        }, 250);
        return () => clearTimeout(debounceRef.current);
    }, [searchInput]);

    const showPms = activeLayer === "all" || activeLayer === "pms";
    const showAvail = activeLayer === "all" || activeLayer === "availability";
    const showCerts = activeLayer === "all" || activeLayer === "certificates";

    const fetchCalendar = useCallback(
        async (isSilent = false) => {
            if (!endpoints?.calendarSummary) return;
            if (isSilent) setRefreshing(true);
            else setLoading(true);
            try {
                const res = await window.axios.get(endpoints.calendarSummary, {
                    params: {
                        month,
                        search: search || undefined,
                    },
                });
                const payload = res.data || null;
                setCalendarData(payload);

                // Keep selectedDate valid within current month
                if (payload?.days) {
                    const keys = Object.keys(payload.days);
                    setSelectedDate((prev) => {
                        if (prev && payload.days[prev]) return prev;
                        if (payload.today && payload.days[payload.today]) {
                            return payload.today;
                        }
                        return keys[0] || null;
                    });
                }
            } catch (error) {
                addToast?.(
                    extractErrorMessage(
                        error,
                        "Unable to load calendar summary."
                    ),
                    "error"
                );
            } finally {
                setLoading(false);
                setRefreshing(false);
            }
        },
        [endpoints?.calendarSummary, month, search, addToast]
    );

    useEffect(() => {
        fetchCalendar(false);
    }, [fetchCalendar]);

    const gridCells = useMemo(() => {
        if (!calendarData?.days) return [];
        const startPad = Number(calendarData.start_weekday || 0);
        const cells = [];
        for (let i = 0; i < startPad; i++) {
            cells.push(null);
        }
        Object.values(calendarData.days).forEach((dayObj) => {
            cells.push(dayObj);
        });
        while (cells.length % 7 !== 0) {
            cells.push(null);
        }
        return cells;
    }, [calendarData]);

    const selectedDayData = useMemo(() => {
        if (!selectedDate || !calendarData?.days) return null;
        return calendarData.days[selectedDate] || null;
    }, [selectedDate, calendarData]);

    const handleGoToday = () => {
        const todayMonth = getCurrentMonthKey();
        if (month === todayMonth && calendarData?.today) {
            setSelectedDate(calendarData.today);
        } else {
            setMonth(todayMonth);
            setSelectedDate(null);
        }
    };

    const handleOpenDatePicker = () => {
        const input = dateJumpInputRef.current;
        if (!input) return;
        if (typeof input.showPicker === "function") {
            try {
                input.showPicker();
                return;
            } catch {
                // Fallback below
            }
        }
        input.focus();
        input.click();
    };

    const handleJumpToDate = (pickedDate) => {
        if (!pickedDate || !/^\d{4}-\d{2}-\d{2}$/.test(pickedDate)) return;
        const targetMonth = pickedDate.slice(0, 7);
        setSelectedDate(pickedDate);
        if (targetMonth !== month) {
            setMonth(targetMonth);
        }
    };

    const openEditModal = (item) => {
        setEditTarget(item);
        setEditDateValue(item.predicted_due_date || "");
        setEditNoteValue(item.adjustment_note || "");
    };

    const handleSavePmsDate = async (e) => {
        e.preventDefault();
        if (!editTarget || !editDateValue || !endpoints?.updateForecastDate) {
            return;
        }
        setSavingEdit(true);
        try {
            await window.axios.patch(
                endpoints.updateForecastDate(editTarget.forecast_id),
                {
                    next_service_date: editDateValue,
                    note: editNoteValue.trim() || null,
                }
            );
            addToast?.("Next PMS date updated.", "success");
            const targetMonth = editDateValue.slice(0, 7);
            setEditTarget(null);
            if (targetMonth && targetMonth !== month) {
                setSelectedDate(editDateValue);
                setMonth(targetMonth);
            } else {
                setSelectedDate(editDateValue);
                await fetchCalendar(true);
            }
        } catch (error) {
            addToast?.(
                extractErrorMessage(error, "Unable to update PMS date."),
                "error"
            );
        } finally {
            setSavingEdit(false);
        }
    };

    return (
        <div className="flex flex-col gap-4">
            {/* Compact Header & Controls */}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-2.5">
                    <div
                        className="w-9 h-9 rounded-xl flex items-center justify-center text-white shrink-0"
                        style={{ background: "#10213F" }}
                    >
                        <CalendarIcon size={18} />
                    </div>
                    <div>
                        <h1 className="text-lg font-extrabold text-[#10213F] leading-tight m-0">
                            Calendar Summary
                        </h1>
                        <p className="text-xs text-slate-500 m-0">
                            {calendarData?.month_label || month}
                        </p>
                    </div>
                </div>

                <div className="flex items-center gap-2 flex-wrap">
                    <div className="relative inline-flex items-center">
                        <button
                            type="button"
                            title="Jump to date"
                            aria-label="Pick a specific date"
                            onClick={handleOpenDatePicker}
                            className="inline-flex items-center justify-center px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:text-[#2563EB] cursor-pointer"
                        >
                            <CalendarIcon size={15} />
                        </button>
                        <input
                            ref={dateJumpInputRef}
                            type="date"
                            aria-label="Jump to date"
                            value={selectedDate || `${month}-01`}
                            onChange={(e) => handleJumpToDate(e.target.value)}
                            className="sr-only"
                            tabIndex={-1}
                        />
                    </div>
                    <div className="inline-flex items-center rounded-lg border border-slate-200 bg-white overflow-hidden">
                        <button
                            type="button"
                            aria-label="Previous month"
                            onClick={() => setMonth((m) => shiftMonth(m, -1))}
                            className="px-2.5 py-1.5 text-slate-600 hover:bg-slate-50 cursor-pointer"
                        >
                            <ChevronLeft size={15} />
                        </button>
                        <button
                            type="button"
                            onClick={handleGoToday}
                            className="px-3 py-1.5 text-xs font-bold text-[#10213F] border-x border-slate-200 hover:bg-slate-50 cursor-pointer"
                        >
                            Today
                        </button>
                        <button
                            type="button"
                            aria-label="Next month"
                            onClick={() => setMonth((m) => shiftMonth(m, 1))}
                            className="px-2.5 py-1.5 text-slate-600 hover:bg-slate-50 cursor-pointer"
                        >
                            <ChevronRight size={15} />
                        </button>
                    </div>

                    <button
                        type="button"
                        onClick={() => fetchCalendar(true)}
                        disabled={refreshing}
                        className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                        <RefreshCw
                            size={13}
                            className={refreshing ? "animate-spin" : ""}
                        />
                        Refresh
                    </button>
                </div>
            </div>

            {/* Layer Filter Pills + Search */}
            <div className="bg-white rounded-xl border border-slate-200 p-3 flex flex-wrap items-center justify-between gap-2.5 shadow-xs">
                <div className="flex items-center gap-1.5 flex-wrap">
                    {LAYER_OPTIONS.map((layer) => (
                        <button
                            key={layer.id}
                            type="button"
                            onClick={() => setActiveLayer(layer.id)}
                            className={`px-3 py-1.5 rounded-full text-xs font-bold border transition-colors cursor-pointer ${
                                activeLayer === layer.id
                                    ? "bg-[#2563EB] text-white border-[#2563EB]"
                                    : "bg-white text-slate-600 border-slate-200 hover:bg-slate-50"
                            }`}
                        >
                            {layer.label}
                        </button>
                    ))}
                </div>

                <div className="relative w-full sm:w-64">
                    <Search
                        size={14}
                        className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"
                    />
                    <input
                        type="text"
                        value={searchInput}
                        onChange={(e) => setSearchInput(e.target.value)}
                        placeholder="Search customer or technician..."
                        className="w-full pl-8 pr-3 py-1.5 text-xs rounded-lg border border-slate-200 bg-slate-50/70 focus:bg-white focus:border-[#2563EB] focus:outline-none text-slate-800"
                    />
                </div>
            </div>

            {/* Main Split: Calendar Grid + Selected Day Detail Panel */}
            <div className="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_370px] gap-4 items-start">
                {/* Monthly Calendar Grid */}
                <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    {/* Weekday Headers */}
                    <div className="grid grid-cols-7 border-b border-slate-200 bg-[#F8FAFC]">
                        {WEEKDAYS.map((day, idx) => (
                            <div
                                key={day}
                                className={`py-2.5 text-center text-[11px] font-bold uppercase tracking-wider ${
                                    idx === 0
                                        ? "text-rose-500"
                                        : "text-slate-500"
                                }`}
                            >
                                {day}
                            </div>
                        ))}
                    </div>

                    {loading ? (
                        <div className="py-20 text-center text-xs text-slate-500">
                            Loading calendar...
                        </div>
                    ) : (
                        <div className="grid grid-cols-7">
                            {gridCells.map((cell, idx) => {
                                if (!cell) {
                                    return (
                                        <div
                                            key={`pad-${idx}`}
                                            className="min-h-[82px] sm:min-h-[96px] bg-slate-50/50 border-b border-r border-slate-100"
                                        />
                                    );
                                }

                                const isSelected = selectedDate === cell.date;
                                const pmsCount = cell.pms?.length || 0;
                                const certCount = cell.certificates?.length || 0;
                                const avail = cell.availability || {};
                                const isOff = cell.is_sunday || cell.is_disabled;
                                const pmsUrgency =
                                    pmsCount > 0
                                        ? getHighestPmsUrgency(cell.pms)
                                        : null;
                                const pmsStyle = pmsUrgency
                                    ? PMS_STYLES[pmsUrgency]
                                    : null;
                                const hasExpiredCert = cell.certificates?.some(
                                    (c) => c.status === "Expired"
                                );

                                return (
                                    <button
                                        key={cell.date}
                                        type="button"
                                        onClick={() =>
                                            setSelectedDate(cell.date)
                                        }
                                        className={`min-h-[82px] sm:min-h-[96px] p-1.5 sm:p-2 text-left border-b border-r border-slate-100 flex flex-col justify-between transition-colors cursor-pointer ${
                                            isSelected
                                                ? "bg-blue-50/80 ring-2 ring-inset ring-[#2563EB]"
                                                : isOff
                                                ? "bg-slate-50/70 hover:bg-slate-100/70"
                                                : "bg-white hover:bg-slate-50/80"
                                        }`}
                                    >
                                        <div className="flex items-center justify-between gap-1">
                                            <span
                                                className={`inline-flex items-center justify-center w-6 h-6 rounded-full text-xs font-bold ${
                                                    cell.is_today
                                                        ? "bg-[#2563EB] text-white"
                                                        : cell.is_sunday
                                                        ? "text-rose-500"
                                                        : "text-slate-800"
                                                }`}
                                            >
                                                {cell.day}
                                            </span>
                                            {cell.is_disabled && (
                                                <span
                                                    title={
                                                        cell.disabled_reason ||
                                                        "Disabled"
                                                    }
                                                    className="w-1.5 h-1.5 rounded-full bg-rose-400 shrink-0"
                                                />
                                            )}
                                        </div>

                                        {/* Compact Layer Indicators */}
                                        <div className="flex flex-col gap-1 mt-1">
                                            {showPms && pmsCount > 0 && pmsStyle && (
                                                <span
                                                    style={{
                                                        background: pmsStyle.bg,
                                                        color: pmsStyle.text,
                                                        border: `1px solid ${pmsStyle.border}`,
                                                    }}
                                                    className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold truncate"
                                                >
                                                    <span
                                                        style={{
                                                            background:
                                                                pmsStyle.dot,
                                                        }}
                                                        className="w-1.5 h-1.5 rounded-full shrink-0"
                                                    />
                                                    <span className="truncate">
                                                        {pmsCount} PMS
                                                    </span>
                                                </span>
                                            )}

                                            {showAvail &&
                                                avail.total_count > 0 && (
                                                    <span
                                                        className={`inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold truncate ${
                                                            isOff &&
                                                            avail.assigned_count ===
                                                                0
                                                                ? "bg-slate-100 text-slate-500"
                                                                : avail.available_count ===
                                                                  0
                                                                ? "bg-rose-50 text-rose-700"
                                                                : "bg-emerald-50 text-emerald-700"
                                                        }`}
                                                    >
                                                        {isOff &&
                                                        avail.assigned_count ===
                                                            0
                                                            ? "Off"
                                                            : `${avail.available_count}/${avail.total_count} Free`}
                                                    </span>
                                                )}

                                            {showCerts && certCount > 0 && (
                                                <span
                                                    className={`inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold truncate border ${
                                                        hasExpiredCert
                                                            ? "bg-rose-50 text-rose-700 border-rose-200"
                                                            : "bg-amber-50 text-amber-800 border-amber-200"
                                                    }`}
                                                >
                                                    <Award
                                                        size={10}
                                                        className="shrink-0"
                                                    />
                                                    <span className="truncate">
                                                        {certCount}{" "}
                                                        {certCount === 1
                                                            ? "Cert"
                                                            : "Certs"}
                                                    </span>
                                                </span>
                                            )}
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    )}
                </div>

                {/* Selected Day Detail Panel */}
                <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <div
                        className="px-4 py-3.5 border-b border-slate-200 flex items-center justify-between gap-2"
                        style={{ background: "#10213F", color: "#FFFFFF" }}
                    >
                        <div className="min-w-0">
                            <h2 className="text-sm font-extrabold m-0 truncate">
                                {selectedDate
                                    ? formatReadableDate(selectedDate)
                                    : "Select a Date"}
                            </h2>
                            {selectedDayData?.disabled_reason && (
                                <span className="text-[11px] text-amber-200">
                                    {selectedDayData.disabled_reason}
                                </span>
                            )}
                        </div>
                        {selectedDayData?.is_today && (
                            <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-white/15 text-white shrink-0">
                                Today
                            </span>
                        )}
                    </div>

                    <div className="p-4 flex flex-col gap-4 max-h-[680px] overflow-y-auto">
                        {!selectedDayData ? (
                            <p className="text-xs text-slate-500 text-center py-6 m-0">
                                Select a day to inspect details.
                            </p>
                        ) : (
                            <>
                                {/* 1. PMS Forecasts Section */}
                                {showPms && (
                                    <section className="flex flex-col gap-2">
                                        <div className="flex items-center justify-between">
                                            <span className="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                                                <Wrench
                                                    size={12}
                                                    className="text-[#2563EB]"
                                                />
                                                Next PMS
                                            </span>
                                            <span className="text-[11px] font-bold text-slate-400">
                                                {selectedDayData.pms.length}
                                            </span>
                                        </div>

                                        {selectedDayData.pms.length === 0 ? (
                                            <p className="text-xs text-slate-400 bg-slate-50 rounded-lg px-3 py-2.5 m-0">
                                                No PMS due on this date.
                                            </p>
                                        ) : (
                                            selectedDayData.pms.map((item) => {
                                                const st =
                                                    PMS_STYLES[item.status] ||
                                                    PMS_STYLES.Upcoming;
                                                return (
                                                    <div
                                                        key={item.forecast_id}
                                                        className="rounded-xl border border-slate-200 bg-slate-50/50 p-3 flex flex-col gap-2"
                                                    >
                                                        <div className="flex items-start justify-between gap-2">
                                                            <div className="min-w-0">
                                                                <p className="text-xs font-extrabold text-slate-900 m-0 truncate">
                                                                    {
                                                                        item.customer_name
                                                                    }
                                                                </p>
                                                                <p className="text-[11px] text-slate-600 m-0 mt-0.5">
                                                                    {item.unit_summary ||
                                                                        item.recommended_service_name}
                                                                </p>
                                                            </div>
                                                            <span
                                                                style={{
                                                                    background:
                                                                        st.bg,
                                                                    color: st.text,
                                                                    border: `1px solid ${st.border}`,
                                                                }}
                                                                className="text-[10px] font-bold px-2 py-0.5 rounded-full shrink-0"
                                                            >
                                                                {item.status}
                                                            </span>
                                                        </div>

                                                        <div className="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
                                                            <span>
                                                                {item.last_service_formatted
                                                                    ? `Last: ${item.last_service_formatted}`
                                                                    : item.source_service_name}
                                                            </span>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    openEditModal(
                                                                        item
                                                                    )
                                                                }
                                                                className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-blue-200 text-[#2563EB] font-bold hover:bg-blue-50 cursor-pointer"
                                                            >
                                                                <Pencil
                                                                    size={11}
                                                                />
                                                                Edit Date
                                                            </button>
                                                        </div>

                                                        {item.adjustment_note && (
                                                            <p className="text-[11px] text-slate-500 italic m-0 pt-1 border-t border-slate-200/70">
                                                                {
                                                                    item.adjustment_note
                                                                }
                                                            </p>
                                                        )}
                                                    </div>
                                                );
                                            })
                                        )}
                                    </section>
                                )}

                                {/* 2. Technician Availability Section */}
                                {showAvail && (
                                    <section className="flex flex-col gap-2 pt-2 border-t border-slate-100">
                                        <div className="flex items-center justify-between">
                                            <span className="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                                                <Users
                                                    size={12}
                                                    className="text-emerald-600"
                                                />
                                                Availability
                                            </span>
                                            <span className="text-[11px] font-bold text-slate-500">
                                                {
                                                    selectedDayData.availability
                                                        .available_count
                                                }
                                                /
                                                {
                                                    selectedDayData.availability
                                                        .total_count
                                                }{" "}
                                                Free
                                            </span>
                                        </div>

                                        {selectedDayData.availability
                                            .available.length > 0 && (
                                            <div className="flex flex-col gap-1">
                                                <span className="text-[10px] font-bold uppercase text-emerald-700">
                                                    Available (
                                                    {
                                                        selectedDayData
                                                            .availability
                                                            .available.length
                                                    }
                                                    )
                                                </span>
                                                <div className="flex flex-wrap gap-1.5">
                                                    {selectedDayData.availability.available.map(
                                                        (t) => (
                                                            <span
                                                                key={t.user_id}
                                                                className="px-2 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-[11px] font-semibold text-emerald-800"
                                                            >
                                                                {t.name}
                                                            </span>
                                                        )
                                                    )}
                                                </div>
                                            </div>
                                        )}

                                        {selectedDayData.availability.assigned
                                            .length > 0 && (
                                            <div className="flex flex-col gap-1.5">
                                                <span className="text-[10px] font-bold uppercase text-blue-700">
                                                    Assigned / Booked (
                                                    {
                                                        selectedDayData
                                                            .availability
                                                            .assigned.length
                                                    }
                                                    )
                                                </span>
                                                {selectedDayData.availability.assigned.map(
                                                    (t) => (
                                                        <div
                                                            key={t.user_id}
                                                            className="rounded-lg border border-blue-100 bg-blue-50/40 px-2.5 py-2 flex flex-col gap-1"
                                                        >
                                                            <div className="flex items-center justify-between gap-2">
                                                                <span className="text-xs font-bold text-slate-900">
                                                                    {t.name}
                                                                </span>
                                                                <span className="text-[10px] font-bold px-1.5 py-0.5 rounded bg-blue-100 text-blue-700">
                                                                    {
                                                                        t.job_count
                                                                    }{" "}
                                                                    {t.job_count ===
                                                                    1
                                                                        ? "job"
                                                                        : "jobs"}
                                                                </span>
                                                            </div>
                                                            {t.jobs.map(
                                                                (j, idx) => (
                                                                    <div
                                                                        key={`${t.user_id}-${idx}`}
                                                                        className="text-[11px] text-slate-600 flex items-center gap-1.5"
                                                                    >
                                                                        <Clock
                                                                            size={
                                                                                10
                                                                            }
                                                                            className="text-slate-400 shrink-0"
                                                                        />
                                                                        <span className="truncate">
                                                                            {
                                                                                j.time_slot
                                                                            }{" "}
                                                                            ·{" "}
                                                                            {
                                                                                j.service_name
                                                                            }{" "}
                                                                            (
                                                                            {
                                                                                j.client_name
                                                                            }
                                                                            )
                                                                        </span>
                                                                    </div>
                                                                )
                                                            )}
                                                        </div>
                                                    )
                                                )}
                                            </div>
                                        )}

                                        {selectedDayData.availability.off
                                            .length > 0 && (
                                            <div className="flex flex-col gap-1">
                                                <span className="text-[10px] font-bold uppercase text-slate-500">
                                                    Off / Unavailable (
                                                    {
                                                        selectedDayData
                                                            .availability.off
                                                            .length
                                                    }
                                                    )
                                                </span>
                                                <div className="flex flex-wrap gap-1.5">
                                                    {selectedDayData.availability.off.map(
                                                        (t) => (
                                                            <span
                                                                key={t.user_id}
                                                                className="px-2 py-1 rounded-lg bg-slate-100 border border-slate-200 text-[11px] font-medium text-slate-600"
                                                            >
                                                                {t.name}
                                                            </span>
                                                        )
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                    </section>
                                )}

                                {/* 3. Certificates Section */}
                                {showCerts && (
                                    <section className="flex flex-col gap-2 pt-2 border-t border-slate-100">
                                        <div className="flex items-center justify-between">
                                            <span className="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                                                <Award
                                                    size={12}
                                                    className="text-amber-600"
                                                />
                                                Certificates
                                            </span>
                                            <span className="text-[11px] font-bold text-slate-400">
                                                {
                                                    selectedDayData.certificates
                                                        .length
                                                }
                                            </span>
                                        </div>

                                        {selectedDayData.certificates.length ===
                                        0 ? (
                                            <p className="text-xs text-slate-400 bg-slate-50 rounded-lg px-3 py-2.5 m-0">
                                                No certificate expiries on this
                                                date.
                                            </p>
                                        ) : (
                                            selectedDayData.certificates.map(
                                                (c) => {
                                                    const st =
                                                        CERT_STYLES[c.status] ||
                                                        CERT_STYLES.Active;
                                                    return (
                                                        <div
                                                            key={
                                                                c.certification_id
                                                            }
                                                            className="rounded-xl border border-slate-200 bg-slate-50/50 p-3 flex items-center justify-between gap-2"
                                                        >
                                                            <div className="min-w-0">
                                                                <p className="text-xs font-extrabold text-slate-900 m-0 truncate">
                                                                    {
                                                                        c.technician_name
                                                                    }
                                                                </p>
                                                                <p className="text-[11px] text-slate-600 m-0 mt-0.5 truncate">
                                                                    {
                                                                        c.certification_name
                                                                    }
                                                                </p>
                                                                <span className="text-[10px] text-slate-400">
                                                                    {
                                                                        c.expiry_formatted
                                                                    }
                                                                </span>
                                                            </div>
                                                            <span
                                                                style={{
                                                                    background:
                                                                        st.bg,
                                                                    color: st.text,
                                                                    border: `1px solid ${st.border}`,
                                                                }}
                                                                className="text-[10px] font-bold px-2 py-0.5 rounded-full shrink-0"
                                                            >
                                                                {c.status}
                                                            </span>
                                                        </div>
                                                    );
                                                }
                                            )
                                        )}
                                    </section>
                                )}
                            </>
                        )}
                    </div>
                </div>
            </div>

            {/* Minimal Edit Next PMS Date Modal */}
            {editTarget && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-[1px]"
                    onClick={() => !savingEdit && setEditTarget(null)}
                >
                    <div
                        className="w-full max-w-md bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
                            <div>
                                <h3 className="text-sm font-extrabold text-[#10213F] m-0">
                                    Edit Date
                                </h3>
                                <p className="text-xs text-slate-500 m-0 mt-0.5">
                                    {editTarget.customer_name}
                                    {editTarget.unit_summary
                                        ? ` · ${editTarget.unit_summary}`
                                        : ""}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setEditTarget(null)}
                                className="w-7 h-7 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer"
                            >
                                <X size={15} />
                            </button>
                        </div>

                        <form
                            onSubmit={handleSavePmsDate}
                            className="p-5 flex flex-col gap-3.5"
                        >
                            <div>
                                <label
                                    htmlFor="pms-next-service-date"
                                    className="block text-xs font-bold text-slate-700 mb-1"
                                >
                                    Next Service Date
                                </label>
                                <input
                                    id="pms-next-service-date"
                                    type="date"
                                    required
                                    value={editDateValue}
                                    onChange={(e) =>
                                        setEditDateValue(e.target.value)
                                    }
                                    className="w-full px-3 py-2 text-sm rounded-lg border border-slate-200 focus:border-[#2563EB] focus:outline-none"
                                />
                            </div>

                            <div>
                                <label
                                    htmlFor="pms-adjust-note"
                                    className="block text-xs font-bold text-slate-700 mb-1"
                                >
                                    Note (optional)
                                </label>
                                <input
                                    id="pms-adjust-note"
                                    type="text"
                                    maxLength={500}
                                    placeholder="Reason for adjustment"
                                    value={editNoteValue}
                                    onChange={(e) =>
                                        setEditNoteValue(e.target.value)
                                    }
                                    className="w-full px-3 py-2 text-xs rounded-lg border border-slate-200 focus:border-[#2563EB] focus:outline-none"
                                />
                            </div>

                            <div className="flex items-center justify-end gap-2 pt-2">
                                <button
                                    type="button"
                                    disabled={savingEdit}
                                    onClick={() => setEditTarget(null)}
                                    className="px-3.5 py-2 rounded-lg border border-slate-200 bg-white text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={savingEdit || !editDateValue}
                                    className="px-4 py-2 rounded-lg bg-[#2563EB] text-white text-xs font-bold hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                                >
                                    {savingEdit ? "Saving..." : "Save"}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </div>
    );
}
