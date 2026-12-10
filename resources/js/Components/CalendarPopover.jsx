import { useMemo, useState } from "react";
import {
    Award,
    CalendarCheck,
    CalendarClock,
    CalendarOff,
    ChevronLeft,
    ChevronRight,
    RotateCcw,
} from "lucide-react";

const ROLE_HEADER = {
    1: {
        title: "Team Schedule",
        subtitle: "Appointments, maintenance reminders, and certifications.",
    },
    2: {
        title: "Team Schedule",
        subtitle: "Appointments, maintenance reminders, and certifications.",
    },
    3: {
        title: "Booking Schedule",
        subtitle: "Upcoming appointments, reminders, and closed dates.",
    },
    4: {
        title: "Schedule & Reminders",
        subtitle: "Upcoming jobs and team equipment dates.",
    },
    5: {
        title: "My Schedule",
        subtitle: "Your assigned jobs and certification dates.",
    },
    7: {
        title: "Crew Schedule",
        subtitle: "Team jobs, maintenance reminders, and certifications.",
    },
};

function getEventPresentation(ev) {
    if (ev.is_disabled_date || ev.type === "Disabled Date") {
        return {
            category: "Closed Date",
            Icon: CalendarOff,
            bg: "bg-amber-50",
            text: "text-amber-600",
            ring: "ring-amber-100",
            title: ev.title?.replace(/^Closed:\s*/i, "") || "Closed Date",
            timeLabel: "No Bookings",
        };
    }

    if (ev.type === "Maintenance Forecast") {
        return {
            category: "Maintenance Reminder",
            Icon: CalendarClock,
            bg: "bg-violet-50",
            text: "text-violet-600",
            ring: "ring-violet-100",
            title: ev.title?.replace(/^Forecast:\s*/i, "") || "Maintenance Reminder",
            timeLabel: "Upcoming Service",
        };
    }

    if (
        ev.type === "My Certification" ||
        ev.type === "Crew Certification"
    ) {
        return {
            category:
                ev.type === "My Certification"
                    ? "My Certification"
                    : "Team Certification",
            Icon: Award,
            bg: "bg-rose-50",
            text: "text-rose-600",
            ring: "ring-rose-100",
            title:
                ev.title?.replace(/^Cert Expiry\s*/i, "") ||
                "Certification Renewal",
            timeLabel: "Renewal Due",
        };
    }

    return {
        category: ev.type === "Squad Dispatch" ? "Team Job" : "Appointment",
        Icon: CalendarCheck,
        bg: "bg-blue-50",
        text: "text-blue-600",
        ring: "ring-blue-100",
        title: ev.title || "Scheduled Service",
        timeLabel: ev.time || "Scheduled",
    };
}

function formatReadableDate(isoDate) {
    if (!isoDate) return "";
    const d = new Date(`${isoDate}T00:00:00`);
    if (Number.isNaN(d.getTime())) return isoDate;
    return d.toLocaleDateString("en-US", {
        month: "short",
        day: "numeric",
        year: "numeric",
    });
}

export default function CalendarPopover({
    roleId,
    calMonth,
    setCalMonth,
    calendarCells = [],
    selectedDate,
    setSelectedDate,
    todayStr,
    calendarEvents = [],
    filteredCalendarEvents = [],
    isManagerOrAdmin = false,
    disableDateReason = "",
    setDisableDateReason,
    submittingDisable = false,
    onToggleDisableDate,
    onNavigate,
    onClose,
}) {
    const [activeFilter, setActiveFilter] = useState("all");

    const header = ROLE_HEADER[Number(roleId)] || {
        title: "Schedule & Reminders",
        subtitle: "Upcoming appointments and important dates.",
    };

    const visibleEvents = useMemo(() => {
        return filteredCalendarEvents.filter((ev) => {
            if (activeFilter === "all") return true;
            if (activeFilter === "appointments") {
                return ev.type === "Booking" || ev.type === "Squad Dispatch";
            }
            if (activeFilter === "reminders") {
                return ev.type === "Maintenance Forecast";
            }
            if (activeFilter === "certifications") {
                return (
                    ev.type === "My Certification" ||
                    ev.type === "Crew Certification"
                );
            }
            if (activeFilter === "closed") {
                return Boolean(ev.is_disabled_date);
            }
            return true;
        });
    }, [filteredCalendarEvents, activeFilter]);

    return (
        <div className="fixed left-3 right-3 top-14 sm:left-auto sm:absolute sm:right-0 sm:top-12 sm:w-[430px] bg-white rounded-xl shadow-xl border border-slate-200 overflow-hidden z-50">
            {/* Header */}
            <div className="p-4 bg-[#10213F] text-white flex items-center justify-between gap-2">
                <div className="min-w-0">
                    <h3 className="text-sm font-bold tracking-tight">
                        {header.title}
                    </h3>
                </div>
                <div className="flex items-center gap-1 flex-shrink-0">
                    <button
                        type="button"
                        onClick={() =>
                            setCalMonth(
                                new Date(
                                    calMonth.getFullYear(),
                                    calMonth.getMonth() - 1,
                                    1,
                                ),
                            )
                        }
                        className="w-7 h-7 rounded-lg bg-white/15 hover:bg-white/25 flex items-center justify-center text-white transition"
                    >
                        <ChevronLeft size={14} />
                    </button>
                    <span className="text-xs font-semibold px-1.5 whitespace-nowrap">
                        {calMonth.toLocaleDateString("en-US", {
                            month: "short",
                            year: "numeric",
                        })}
                    </span>
                    <button
                        type="button"
                        onClick={() =>
                            setCalMonth(
                                new Date(
                                    calMonth.getFullYear(),
                                    calMonth.getMonth() + 1,
                                    1,
                                ),
                            )
                        }
                        className="w-7 h-7 rounded-lg bg-white/15 hover:bg-white/25 flex items-center justify-center text-white transition"
                    >
                        <ChevronRight size={14} />
                    </button>
                </div>
            </div>

            {/* Calendar Grid */}
            <div className="p-3.5 bg-slate-50/80 border-b border-slate-200">
                <div className="grid grid-cols-7 text-center text-[10px] font-bold text-slate-400 uppercase pb-1.5">
                    {["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"].map((d) => (
                        <span key={d}>{d}</span>
                    ))}
                </div>
                <div className="grid grid-cols-7 gap-1">
                    {calendarCells.map((cell, idx) => {
                        if (!cell) {
                            return <div key={`empty_${idx}`} className="h-8" />;
                        }
                        const isSelected = selectedDate === cell.iso;
                        const isToday = cell.iso === todayStr;
                        const isDisabledDate = cell.events.some(
                            (ev) => ev.is_disabled_date,
                        );
                        const hasEvents = cell.events.length > 0;

                        return (
                            <button
                                key={cell.iso}
                                type="button"
                                onClick={() =>
                                    setSelectedDate(isSelected ? null : cell.iso)
                                }
                                className={`h-8 rounded-lg text-xs font-semibold flex flex-col items-center justify-center relative transition ${
                                    isSelected
                                        ? "bg-[#10213F] text-white"
                                        : isDisabledDate
                                        ? "bg-amber-50 text-amber-900 border border-amber-200"
                                        : isToday
                                        ? "bg-blue-50 text-blue-600 border border-blue-200"
                                        : hasEvents
                                        ? "bg-white text-slate-800 border border-slate-200 hover:bg-blue-50"
                                        : "text-slate-500 hover:bg-slate-200/60"
                                }`}
                            >
                                <span>{cell.day}</span>
                                {hasEvents && (
                                    <span
                                        className={`w-1.5 h-1.5 rounded-full absolute bottom-1 ${
                                            isSelected
                                                ? "bg-white"
                                                : isDisabledDate
                                                ? "bg-amber-500"
                                                : "bg-blue-600"
                                        }`}
                                    />
                                )}
                            </button>
                        );
                    })}
                </div>

                <div className="flex items-center justify-between pt-2.5 text-[11px] text-slate-500">
                    <span>
                        {selectedDate
                            ? `Schedule for ${formatReadableDate(selectedDate)}`
                            : "Showing all upcoming dates"}
                    </span>
                    {selectedDate && (
                        <button
                            type="button"
                            onClick={() => setSelectedDate(null)}
                            className="font-semibold text-blue-600 hover:underline"
                        >
                            Show All
                        </button>
                    )}
                </div>

                {/* Manager / Super Admin: Quick Toggle Closed Date (existing logic preserved) */}
                {isManagerOrAdmin &&
                    selectedDate &&
                    (() => {
                        const selectedDateObj = new Date(selectedDate);
                        const isSunday = selectedDateObj.getDay() === 0;
                        const existingDisabled = (calendarEvents || []).find(
                            (ev) =>
                                ev.date === selectedDate && ev.is_disabled_date,
                        );
                        const hasBookingsOnDate = (calendarEvents || []).some(
                            (ev) =>
                                ev.date === selectedDate &&
                                (ev.type === "Booking" ||
                                    ev.type === "Squad Dispatch"),
                        );

                        if (isSunday) {
                            return (
                                <div className="mt-2 p-2 rounded-lg bg-slate-100 text-[11px] text-slate-600">
                                    Sunday — Regular rest day
                                </div>
                            );
                        }

                        if (selectedDate < todayStr) {
                            return (
                                <div className="mt-2 p-2 rounded-lg bg-slate-100 text-[11px] text-slate-500">
                                    Past dates cannot be closed
                                </div>
                            );
                        }

                        if (existingDisabled) {
                            return (
                                <div className="mt-2 p-2 rounded-lg bg-amber-50 border border-amber-200 text-[11px] flex items-center justify-between gap-2">
                                    <span className="text-amber-900 font-semibold truncate">
                                        Closed:{" "}
                                        {existingDisabled.title.replace(
                                            /^Closed:\s*/,
                                            "",
                                        )}
                                    </span>
                                    <button
                                        type="button"
                                        disabled={submittingDisable}
                                        onClick={() =>
                                            onToggleDisableDate(
                                                selectedDate,
                                                existingDisabled,
                                            )
                                        }
                                        className="px-2.5 py-1 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-[10px] shrink-0 transition inline-flex items-center gap-1"
                                    >
                                        <RotateCcw size={11} />
                                        <span>Reopen Date</span>
                                    </button>
                                </div>
                            );
                        }

                        if (hasBookingsOnDate) {
                            return (
                                <div className="mt-2 p-2 rounded-lg bg-rose-50 border border-rose-200 text-[11px] text-rose-700 font-medium">
                                    This date has active appointments and cannot be closed.
                                </div>
                            );
                        }

                        return (
                            <div className="mt-2 p-2 rounded-lg bg-white border border-slate-200 text-[11px] flex items-center gap-1.5">
                                <input
                                    type="text"
                                    placeholder="Reason to close date (e.g. Holiday) *"
                                    value={disableDateReason}
                                    onChange={(e) =>
                                        setDisableDateReason(e.target.value)
                                    }
                                    className="px-2.5 py-1 rounded-md border border-slate-200 text-xs w-full focus:outline-none focus:ring-1 focus:ring-blue-500"
                                />
                                <button
                                    type="button"
                                    disabled={
                                        submittingDisable ||
                                        !disableDateReason.trim()
                                    }
                                    onClick={() =>
                                        onToggleDisableDate(selectedDate)
                                    }
                                    className={`px-2.5 py-1 rounded-md font-semibold text-[10px] shrink-0 transition ${
                                        disableDateReason.trim()
                                            ? "bg-rose-600 hover:bg-rose-700 text-white cursor-pointer"
                                            : "bg-slate-200 text-slate-400 cursor-not-allowed"
                                    }`}
                                >
                                    Close Date
                                </button>
                            </div>
                        );
                    })()}
            </div>

            {/* Category Filter Bar */}
            <div className="px-3 py-2 bg-white border-b border-slate-100 flex items-center gap-1 overflow-x-auto">
                {[
                    { id: "all", label: "All" },
                    { id: "appointments", label: "Appointments" },
                    { id: "reminders", label: "Reminders" },
                    { id: "certifications", label: "Certifications" },
                    { id: "closed", label: "Closed" },
                ].map((tab) => (
                    <button
                        key={tab.id}
                        type="button"
                        onClick={() => setActiveFilter(tab.id)}
                        className={`px-2.5 py-1 rounded-md text-[11px] font-semibold whitespace-nowrap transition ${
                            activeFilter === tab.id
                                ? "bg-[#10213F] text-white"
                                : "text-slate-600 hover:bg-slate-100"
                        }`}
                    >
                        {tab.label}
                    </button>
                ))}
            </div>

            {/* Schedule Events List */}
            <div className="max-h-64 overflow-y-auto divide-y divide-slate-100 bg-white">
                {visibleEvents.length === 0 ? (
                    <div className="py-10 px-6 text-center">
                        <p className="text-xs font-semibold text-slate-700">
                            No scheduled items
                        </p>
                        <p className="text-[11px] text-slate-400 mt-1">
                            Nothing is scheduled for this selection.
                        </p>
                    </div>
                ) : (
                    visibleEvents.map((ev) => {
                        const pres = getEventPresentation(ev);
                        const IconComp = pres.Icon;

                        return (
                            <div
                                key={ev.id}
                                onClick={() => {
                                    if (onNavigate && ev.target_page) {
                                        onNavigate(ev.target_page);
                                        onClose?.();
                                    }
                                }}
                                className="px-4 py-3 hover:bg-slate-50 transition flex items-start gap-3 cursor-pointer"
                            >
                                <div
                                    className={`w-9 h-9 rounded-full ${pres.bg} ${pres.text} ring-1 ${pres.ring} flex items-center justify-center flex-shrink-0`}
                                >
                                    <IconComp size={16} strokeWidth={2} />
                                </div>

                                <div className="flex-1 min-w-0">
                                    <h4 className="text-xs font-semibold text-slate-900 truncate">
                                        {pres.title}
                                    </h4>
                                    <p className="text-[11px] text-slate-600 truncate mt-0.5">
                                        {ev.subtitle}
                                    </p>
                                    <div className="flex items-center gap-1.5 mt-1 text-[10px] text-slate-400">
                                        <span>{formatReadableDate(ev.date)}</span>
                                        <span>•</span>
                                        <span>{pres.timeLabel}</span>
                                        <span>•</span>
                                        <span className="font-medium text-slate-500">
                                            {pres.category}
                                        </span>
                                    </div>
                                </div>

                                {isManagerOrAdmin && ev.is_disabled_date && (
                                    <button
                                        type="button"
                                        disabled={submittingDisable}
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            onToggleDisableDate(ev.date, ev);
                                        }}
                                        className="px-2 py-1 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-semibold text-[10px] border border-emerald-200 flex items-center gap-1 flex-shrink-0"
                                        title="Reopen this date for bookings"
                                    >
                                        <RotateCcw size={11} />
                                        <span>Reopen</span>
                                    </button>
                                )}
                            </div>
                        );
                    })
                )}
            </div>
        </div>
    );
}
