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

const TECH_STATUS_OPTIONS = ["Leave", "Vacation", "Suspended", "Absent"];

const TECH_STATUS_STYLES = {
    Leave: { bg: "#FFFBEB", text: "#B45309", border: "#FDE68A", dot: "#F59E0B" },
    Vacation: { bg: "#EFF6FF", text: "#1D4ED8", border: "#BFDBFE", dot: "#2563EB" },
    Suspended: { bg: "#FEF2F2", text: "#B91C1C", border: "#FECACA", dot: "#EF4444" },
    Absent: { bg: "#FFF7ED", text: "#C2410C", border: "#FED7AA", dot: "#EA580C" },
};

function computeInclusiveDays(startYmd, endYmd) {
    if (!startYmd || !/^\d{4}-\d{2}-\d{2}$/.test(startYmd)) return null;
    if (!endYmd || !/^\d{4}-\d{2}-\d{2}$/.test(endYmd)) return null;
    const [sy, sm, sd] = startYmd.split("-").map(Number);
    const [ey, em, ed] = endYmd.split("-").map(Number);
    const startUtc = Date.UTC(sy, sm - 1, sd);
    const endUtc = Date.UTC(ey, em - 1, ed);
    if (endUtc < startUtc) return null;
    return Math.round((endUtc - startUtc) / 86400000) + 1;
}

function formatShortSpan(startYmd, endYmd) {
    const fmt = (ymd) => {
        if (!ymd || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return "";
        const [y, m, d] = ymd.split("-").map(Number);
        return new Date(y, m - 1, d).toLocaleDateString("en-US", {
            month: "short",
            day: "numeric",
        });
    };
    if (!startYmd) return "";
    if (!endYmd) return `From ${fmt(startYmd)} · Until lifted`;
    if (startYmd === endYmd) return fmt(startYmd);
    return `${fmt(startYmd)} – ${fmt(endYmd)}`;
}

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

    // Technician Status Management modal state (Manager & Super Admin only)
    const [statusModalOpen, setStatusModalOpen] = useState(false);
    const [statusForm, setStatusForm] = useState({
        id: null,
        technician_id: "",
        status: "Leave",
        start_date: "",
        end_date: "",
        reason: "",
    });
    const [savingStatus, setSavingStatus] = useState(false);
    const [clearingStatus, setClearingStatus] = useState(false);
    const [statusConflicts, setStatusConflicts] = useState([]);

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

    const canManageStatus = Boolean(
        calendarData?.can_manage_technician_status &&
            endpoints?.calendarTechnicianStatus
    );

    const openStatusModal = (preset = {}) => {
        if (!canManageStatus) return;
        const baseDate = preset.start_date || selectedDate || calendarData?.today || `${month}-01`;
        const nextStatus = preset.status || "Leave";
        const defaultEnd =
            preset.end_date !== undefined
                ? preset.end_date || ""
                : nextStatus === "Suspended"
                ? ""
                : baseDate;
        setStatusForm({
            id: preset.id || null,
            technician_id: preset.technician_id
                ? String(preset.technician_id)
                : String(calendarData?.technicians?.[0]?.user_id || ""),
            status: nextStatus,
            start_date: baseDate,
            end_date: defaultEnd,
            reason: preset.reason || "",
        });
        setStatusConflicts(Array.isArray(preset.jobs) ? preset.jobs : []);
        setStatusModalOpen(true);
    };

    const handleSaveTechStatus = async (e) => {
        e.preventDefault();
        if (!canManageStatus || !statusForm.technician_id || !statusForm.start_date) {
            return;
        }
        const needsEndDate = ["Leave", "Vacation"].includes(statusForm.status);
        if (needsEndDate && !statusForm.end_date) {
            addToast?.(`End date is required for ${statusForm.status}.`, "error");
            return;
        }
        setSavingStatus(true);
        try {
            const payload = {
                id: statusForm.id || undefined,
                technician_id: Number(statusForm.technician_id),
                status: statusForm.status,
                start_date: statusForm.start_date,
                end_date:
                    statusForm.status === "Suspended"
                        ? statusForm.end_date || null
                        : statusForm.end_date || statusForm.start_date,
                reason: statusForm.reason.trim() || null,
            };
            const { data } = await window.axios.post(
                endpoints.calendarTechnicianStatus,
                payload
            );
            const conflicts = Array.isArray(data?.conflicting_bookings)
                ? data.conflicting_bookings
                : [];
            if (conflicts.length > 0) {
                addToast?.(
                    `${data?.message || "Status saved."} Note: ${conflicts.length} conflicting booking(s) exist.`,
                    "info"
                );
            } else {
                addToast?.(data?.message || "Technician status updated.", "success");
            }
            setStatusModalOpen(false);
            await fetchCalendar(true);
        } catch (error) {
            addToast?.(
                extractErrorMessage(error, "Unable to save technician status."),
                "error"
            );
        } finally {
            setSavingStatus(false);
        }
    };

    const handleClearTechStatus = async () => {
        if (!canManageStatus || !statusForm.id || !endpoints?.deleteCalendarTechnicianStatus) {
            return;
        }
        setClearingStatus(true);
        try {
            const { data } = await window.axios.delete(
                endpoints.deleteCalendarTechnicianStatus(statusForm.id)
            );
            addToast?.(data?.message || "Technician set back to available.", "success");
            setStatusModalOpen(false);
            await fetchCalendar(true);
        } catch (error) {
            addToast?.(
                extractErrorMessage(error, "Unable to clear technician status."),
                "error"
            );
        } finally {
            setClearingStatus(false);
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

                                            {showAvail &&
                                                (avail.unavailable_count || 0) > 0 && (
                                                    <span
                                                        className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold truncate bg-amber-50 text-amber-800 border border-amber-200"
                                                        title={(avail.unavailable || [])
                                                            .map((u) => `${u.name}: ${u.status}`)
                                                            .join(", ")}
                                                    >
                                                        <span className="w-1.5 h-1.5 rounded-full bg-amber-500 shrink-0" />
                                                        <span className="truncate">
                                                            {avail.unavailable_count === 1 &&
                                                            avail.unavailable?.[0]?.status
                                                                ? `1 ${avail.unavailable[0].status}`
                                                                : `${avail.unavailable_count} Unavail`}
                                                        </span>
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
                                {showAvail && (() => {
                                    const unavailList = Array.isArray(selectedDayData.availability.unavailable)
                                        ? selectedDayData.availability.unavailable
                                        : [];
                                    const restOffList = (selectedDayData.availability.off || []).filter(
                                        (t) => !t.is_status_override
                                    );
                                    return (
                                    <section className="flex flex-col gap-2.5 pt-2 border-t border-slate-100">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                                                <Users
                                                    size={12}
                                                    className="text-emerald-600"
                                                />
                                                Availability
                                            </span>
                                            <div className="flex items-center gap-2">
                                                <span className="text-[11px] font-bold text-slate-500">
                                                    {selectedDayData.availability.available_count}/
                                                    {selectedDayData.availability.total_count} Free
                                                </span>
                                                {canManageStatus && (
                                                    <button
                                                        type="button"
                                                        onClick={() => openStatusModal({})}
                                                        className="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-[#10213F] text-white text-[10px] font-bold hover:bg-[#1E3A6E] cursor-pointer"
                                                    >
                                                        + Set Status
                                                    </button>
                                                )}
                                            </div>
                                        </div>

                                        {unavailList.length > 0 && (
                                            <div className="flex flex-col gap-1.5">
                                                <span className="text-[10px] font-bold uppercase text-amber-700">
                                                    Unavailable ({unavailList.length})
                                                </span>
                                                {unavailList.map((t) => {
                                                    const st =
                                                        TECH_STATUS_STYLES[t.status] ||
                                                        TECH_STATUS_STYLES.Leave;
                                                    return (
                                                        <div
                                                            key={`unavail-${t.user_id}-${t.status_schedule_id}`}
                                                            style={{
                                                                background: st.bg,
                                                                borderColor: st.border,
                                                            }}
                                                            className="rounded-lg border px-2.5 py-2 flex flex-col gap-1"
                                                        >
                                                            <div className="flex items-center justify-between gap-2">
                                                                <div className="flex items-center gap-1.5 min-w-0">
                                                                    <span
                                                                        style={{ background: st.dot }}
                                                                        className="w-2 h-2 rounded-full shrink-0"
                                                                    />
                                                                    <span className="text-xs font-bold text-slate-900 truncate">
                                                                        {t.name}
                                                                    </span>
                                                                </div>
                                                                <div className="flex items-center gap-1 shrink-0">
                                                                    <span
                                                                        style={{
                                                                            color: st.text,
                                                                            borderColor: st.border,
                                                                        }}
                                                                        className="text-[10px] font-extrabold px-1.5 py-0.5 rounded-full bg-white border"
                                                                    >
                                                                        {t.status}
                                                                    </span>
                                                                    {t.has_conflict && (
                                                                        <span className="text-[10px] font-extrabold px-1.5 py-0.5 rounded-full bg-rose-600 text-white">
                                                                            Conflict
                                                                        </span>
                                                                    )}
                                                                    {canManageStatus && (
                                                                        <button
                                                                            type="button"
                                                                            title="Edit or clear status"
                                                                            aria-label={`Edit status for ${t.name}`}
                                                                            onClick={() =>
                                                                                openStatusModal({
                                                                                    id: t.status_schedule_id,
                                                                                    technician_id: t.user_id,
                                                                                    status: t.status,
                                                                                    start_date: t.start_date,
                                                                                    end_date: t.end_date,
                                                                                    reason: t.reason,
                                                                                    jobs: t.jobs,
                                                                                })
                                                                            }
                                                                            className="p-1 rounded hover:bg-white/70 text-slate-600 cursor-pointer"
                                                                        >
                                                                            <Pencil size={11} />
                                                                        </button>
                                                                    )}
                                                                </div>
                                                            </div>
                                                            <div className="flex items-center justify-between gap-2 text-[11px] text-slate-600">
                                                                <span>
                                                                    {formatShortSpan(t.start_date, t.end_date)}
                                                                    {t.duration_days
                                                                        ? ` · ${t.duration_days} ${t.duration_days === 1 ? "day" : "days"}`
                                                                        : ""}
                                                                </span>
                                                            </div>
                                                            {t.reason && (
                                                                <p className="text-[11px] text-slate-600 italic m-0">
                                                                    {t.reason}
                                                                </p>
                                                            )}
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        )}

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
                                                        (t) =>
                                                            canManageStatus ? (
                                                                <button
                                                                    key={t.user_id}
                                                                    type="button"
                                                                    title="Set unavailability status"
                                                                    onClick={() =>
                                                                        openStatusModal({
                                                                            technician_id: t.user_id,
                                                                        })
                                                                    }
                                                                    className="px-2 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-[11px] font-semibold text-emerald-800 cursor-pointer transition-colors"
                                                                >
                                                                    {t.name}
                                                                </button>
                                                            ) : (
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
                                                                <div className="flex items-center gap-1">
                                                                    <span className="text-[10px] font-bold px-1.5 py-0.5 rounded bg-blue-100 text-blue-700">
                                                                        {t.job_count}{" "}
                                                                        {t.job_count === 1 ? "job" : "jobs"}
                                                                    </span>
                                                                    {canManageStatus && !t.unavailable_status && (
                                                                        <button
                                                                            type="button"
                                                                            title="Set status"
                                                                            aria-label={`Set status for ${t.name}`}
                                                                            onClick={() =>
                                                                                openStatusModal({
                                                                                    technician_id: t.user_id,
                                                                                    jobs: t.jobs,
                                                                                })
                                                                            }
                                                                            className="p-1 rounded hover:bg-blue-100 text-slate-500 cursor-pointer"
                                                                        >
                                                                            <Pencil size={10} />
                                                                        </button>
                                                                    )}
                                                                </div>
                                                            </div>
                                                            {t.jobs.map(
                                                                (j, idx) => (
                                                                    <div
                                                                        key={`${t.user_id}-${idx}`}
                                                                        className="text-[11px] text-slate-600 flex items-center gap-1.5"
                                                                    >
                                                                        <Clock
                                                                            size={10}
                                                                            className="text-slate-400 shrink-0"
                                                                        />
                                                                        <span className="truncate">
                                                                            {j.time_slot} · {j.service_name} ({j.client_name})
                                                                        </span>
                                                                    </div>
                                                                )
                                                            )}
                                                        </div>
                                                    )
                                                )}
                                            </div>
                                        )}

                                        {restOffList.length > 0 && (
                                            <div className="flex flex-col gap-1">
                                                <span className="text-[10px] font-bold uppercase text-slate-500">
                                                    Rest / Off ({restOffList.length})
                                                </span>
                                                <div className="flex flex-wrap gap-1.5">
                                                    {restOffList.map((t) => (
                                                        <span
                                                            key={t.user_id}
                                                            className="px-2 py-1 rounded-lg bg-slate-100 border border-slate-200 text-[11px] font-medium text-slate-600"
                                                        >
                                                            {t.name}
                                                        </span>
                                                    ))}
                                                </div>
                                            </div>
                                        )}
                                    </section>
                                    );
                                })()}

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

            {/* Set Technician Status Modal (Manager & Super Admin only) */}
            {statusModalOpen && canManageStatus && (() => {
                const isSuspended = statusForm.status === "Suspended";
                const isEndRequired = ["Leave", "Vacation"].includes(statusForm.status);
                const effectiveEnd = isSuspended
                    ? statusForm.end_date
                    : statusForm.end_date || statusForm.start_date;
                const durationDays = computeInclusiveDays(statusForm.start_date, effectiveEnd);

                return (
                    <div
                        className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-[1px]"
                        onClick={() => !savingStatus && !clearingStatus && setStatusModalOpen(false)}
                    >
                        <div
                            className="w-full max-w-md bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden"
                            onClick={(e) => e.stopPropagation()}
                        >
                            <div className="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
                                <div>
                                    <h3 className="text-sm font-extrabold text-[#10213F] m-0">
                                        {statusForm.id ? "Update Technician Status" : "Set Technician Status"}
                                    </h3>
                                    <p className="text-xs text-slate-500 m-0 mt-0.5">
                                        Blocks assignment on covered dates.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setStatusModalOpen(false)}
                                    className="w-7 h-7 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer"
                                >
                                    <X size={15} />
                                </button>
                            </div>

                            <form onSubmit={handleSaveTechStatus} className="p-5 flex flex-col gap-3.5">
                                <div>
                                    <label
                                        htmlFor="tech-status-technician"
                                        className="block text-xs font-bold text-slate-700 mb-1"
                                    >
                                        Technician
                                    </label>
                                    <select
                                        id="tech-status-technician"
                                        required
                                        value={statusForm.technician_id}
                                        disabled={Boolean(statusForm.id)}
                                        onChange={(e) =>
                                            setStatusForm((p) => ({
                                                ...p,
                                                technician_id: e.target.value,
                                            }))
                                        }
                                        className="w-full px-3 py-2 text-xs font-semibold rounded-lg border border-slate-200 bg-white focus:border-[#2563EB] focus:outline-none disabled:bg-slate-100"
                                    >
                                        <option value="">Select Technician</option>
                                        {(calendarData?.technicians || []).map((t) => (
                                            <option key={t.user_id} value={t.user_id}>
                                                {t.name} ({t.role_label})
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <span className="block text-xs font-bold text-slate-700 mb-1.5">
                                        Status
                                    </span>
                                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-1.5">
                                        {TECH_STATUS_OPTIONS.map((stOpt) => {
                                            const active = statusForm.status === stOpt;
                                            const stStyle = TECH_STATUS_STYLES[stOpt];
                                            return (
                                                <button
                                                    key={stOpt}
                                                    type="button"
                                                    onClick={() =>
                                                        setStatusForm((p) => ({
                                                            ...p,
                                                            status: stOpt,
                                                            end_date:
                                                                stOpt === "Suspended"
                                                                    ? ""
                                                                    : p.end_date || p.start_date,
                                                        }))
                                                    }
                                                    style={
                                                        active
                                                            ? {
                                                                  background: stStyle.bg,
                                                                  color: stStyle.text,
                                                                  borderColor: stStyle.dot,
                                                              }
                                                            : undefined
                                                    }
                                                    className={`px-2.5 py-2 rounded-lg text-xs font-bold border transition-colors cursor-pointer ${
                                                        active
                                                            ? "ring-1 ring-inset"
                                                            : "bg-white text-slate-600 border-slate-200 hover:bg-slate-50"
                                                    }`}
                                                >
                                                    {stOpt}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs font-bold text-slate-700">
                                            Duration
                                        </span>
                                        <span className="text-[11px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-700">
                                            {isSuspended && !statusForm.end_date
                                                ? "Until lifted"
                                                : durationDays
                                                ? `${durationDays} ${durationDays === 1 ? "day" : "days"}`
                                                : "Select dates"}
                                        </span>
                                    </div>
                                    <div className="grid grid-cols-2 gap-2.5">
                                        <div>
                                            <label
                                                htmlFor="tech-status-from"
                                                className="block text-[11px] font-semibold text-slate-500 mb-1"
                                            >
                                                From
                                            </label>
                                            <input
                                                id="tech-status-from"
                                                type="date"
                                                required
                                                value={statusForm.start_date}
                                                onChange={(e) => {
                                                    const nextStart = e.target.value;
                                                    setStatusForm((p) => ({
                                                        ...p,
                                                        start_date: nextStart,
                                                        end_date:
                                                            p.status === "Suspended"
                                                                ? p.end_date && p.end_date >= nextStart
                                                                    ? p.end_date
                                                                    : ""
                                                                : !p.end_date || p.end_date < nextStart
                                                                ? nextStart
                                                                : p.end_date,
                                                    }));
                                                }}
                                                className="w-full px-2.5 py-2 text-xs rounded-lg border border-slate-200 focus:border-[#2563EB] focus:outline-none"
                                            />
                                        </div>
                                        <div>
                                            <label
                                                htmlFor="tech-status-to"
                                                className="block text-[11px] font-semibold text-slate-500 mb-1"
                                            >
                                                {isSuspended ? "To (optional)" : "To"}
                                            </label>
                                            <input
                                                id="tech-status-to"
                                                type="date"
                                                required={isEndRequired}
                                                min={statusForm.start_date || undefined}
                                                value={statusForm.end_date}
                                                onChange={(e) =>
                                                    setStatusForm((p) => ({
                                                        ...p,
                                                        end_date: e.target.value,
                                                    }))
                                                }
                                                className="w-full px-2.5 py-2 text-xs rounded-lg border border-slate-200 focus:border-[#2563EB] focus:outline-none"
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <label
                                        htmlFor="tech-status-note"
                                        className="block text-xs font-bold text-slate-700 mb-1"
                                    >
                                        Note (optional)
                                    </label>
                                    <input
                                        id="tech-status-note"
                                        type="text"
                                        maxLength={500}
                                        placeholder="Short reason"
                                        value={statusForm.reason}
                                        onChange={(e) =>
                                            setStatusForm((p) => ({
                                                ...p,
                                                reason: e.target.value,
                                            }))
                                        }
                                        className="w-full px-3 py-2 text-xs rounded-lg border border-slate-200 focus:border-[#2563EB] focus:outline-none"
                                    />
                                </div>

                                {statusConflicts.length > 0 && (
                                    <div className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] text-amber-900">
                                        <strong>Booked on this date:</strong>{" "}
                                        {statusConflicts
                                            .map((j) => `${j.booking_ref || "Job"} (${j.client_name})`)
                                            .join(", ")}
                                        . Reassign in Bookings if needed.
                                    </div>
                                )}

                                <div className="flex items-center justify-between gap-2 pt-2 border-t border-slate-100">
                                    <div>
                                        {statusForm.id && endpoints?.deleteCalendarTechnicianStatus && (
                                            <button
                                                type="button"
                                                disabled={clearingStatus || savingStatus}
                                                onClick={handleClearTechStatus}
                                                className="px-3 py-2 rounded-lg border border-emerald-200 bg-emerald-50 text-xs font-bold text-emerald-700 hover:bg-emerald-100 disabled:opacity-50 cursor-pointer"
                                            >
                                                {clearingStatus ? "Clearing..." : "Set Available"}
                                            </button>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <button
                                            type="button"
                                            disabled={savingStatus || clearingStatus}
                                            onClick={() => setStatusModalOpen(false)}
                                            className="px-3.5 py-2 rounded-lg border border-slate-200 bg-white text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer"
                                        >
                                            Cancel
                                        </button>
                                        <button
                                            type="submit"
                                            disabled={savingStatus || clearingStatus || !statusForm.technician_id || !statusForm.start_date}
                                            className="px-4 py-2 rounded-lg bg-[#2563EB] text-white text-xs font-bold hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                                        >
                                            {savingStatus ? "Saving..." : "Save Status"}
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                );
            })()}
        </div>
    );
}
