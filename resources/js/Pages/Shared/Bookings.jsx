
import { useCallback, useEffect, useMemo, useState } from "react";
import { usePage } from "@inertiajs/react";
import Modal from "../../Components/Modal";
import StatusBadge from "../../Components/StatusBadge";
import BookingCalendarPicker from "../../Components/BookingCalendarPicker";
import MaintenanceReminderCountdown from "../../Components/MaintenanceReminderCountdown";
import {
    SUPER_ADMIN_ENDPOINTS,
    extractErrorMessage,
    formatCurrency,
    formatDateTime,
} from "../../utils/superAdmin";
import {
    toLocalYmd,
    isSundayDate,
    resolveScheduleSlots,
    getTodayLocalYmd,
    MAX_DAILY_SLOTS,
    MAX_JOBS_PER_TEAM_PER_DAY,
} from "../../utils/bookingSchedule";

const getTechUnavailableStatusOnDate = (tech, dateYmd) => {
    if (!tech || !dateYmd) return null;
    const schedules = Array.isArray(tech.status_schedules)
        ? tech.status_schedules
        : [];
    return (
        schedules.find(
            (s) =>
                s &&
                s.is_active !== false &&
                s.start_date <= dateYmd &&
                (!s.end_date || s.end_date >= dateYmd),
        ) || null
    );
};

const tabs = [
    "All",
    "Pending",
    "Approved",
    "In-Progress",
    "Completed",
    "Cancelled",
];

const PhoneIcon = ({ size = 13, color = "currentColor" }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
        <path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z" />
    </svg>
);
const MapPinIcon = ({ size = 13, color = "currentColor" }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
        <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z" />
        <circle cx="12" cy="10" r="3" />
    </svg>
);
const CalendarIcon = ({ size = 13, color = "currentColor" }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
        <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
        <line x1="16" y1="2" x2="16" y2="6" />
        <line x1="8" y1="2" x2="8" y2="6" />
        <line x1="3" y1="10" x2="21" y2="10" />
    </svg>
);
const CreditCardIcon = ({ size = 13, color = "currentColor" }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
        <rect x="1" y="4" width="22" height="16" rx="2" ry="2" />
        <line x1="1" y1="10" x2="23" y2="10" />
    </svg>
);
const MailIcon = ({ size = 13, color = "currentColor" }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z" />
        <polyline points="22,6 12,13 2,6" />
    </svg>
);
const UserIcon = ({ size = 13, color = "currentColor" }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
        <path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2" />
        <circle cx="12" cy="7" r="4" />
    </svg>
);
const FileTextIcon = ({ size = 13, color = "currentColor" }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
        <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" />
        <polyline points="14 2 14 8 20 8" />
        <line x1="16" y1="13" x2="8" y2="13" />
        <line x1="16" y1="17" x2="8" y2="17" />
    </svg>
);
const CheckIcon = ({ size = 13, color = "currentColor" }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
        <polyline points="20 6 9 17 4 12" />
    </svg>
);
const WrenchIcon = ({ size = 13, color = "currentColor" }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
        <path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z" />
    </svg>
);
const ReportFlagIcon = ({ size = 14, color = "currentColor" }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
        <path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z" />
        <line x1="4" y1="22" x2="4" y2="15" />
    </svg>
);
const ImageIcon = ({ size = 13, color = "currentColor" }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
        <rect x="3" y="3" width="18" height="18" rx="2" ry="2" />
        <circle cx="8.5" cy="8.5" r="1.5" />
        <polyline points="21 15 16 10 5 21" />
    </svg>
);

const getBookingTechIds = (booking) => {
    const ids = new Set();
    if (booking?.lead_technician_id) ids.add(Number(booking.lead_technician_id));
    if (booking?.assistant_technician_id) ids.add(Number(booking.assistant_technician_id));
    if (booking?.assigned_tech_id) ids.add(Number(booking.assigned_tech_id));
    if (Array.isArray(booking?.assigned_technicians)) {
        booking.assigned_technicians.forEach((t) => {
            if (t?.user_id) ids.add(Number(t.user_id));
        });
    }
    if (Array.isArray(booking?.additional_technicians)) {
        booking.additional_technicians.forEach((t) => {
            if (t?.user_id) ids.add(Number(t.user_id));
        });
    }
    if (Array.isArray(booking?.additional_teams)) {
        booking.additional_teams.forEach((tm) => {
            if (Array.isArray(tm?.members)) {
                tm.members.forEach((m) => {
                    if (m?.user_id) ids.add(Number(m.user_id));
                });
            }
        });
    }
    return Array.from(ids);
};

const getBookingTeamIds = (booking) => {
    const ids = new Set();
    if (booking?.assigned_team_id) ids.add(Number(booking.assigned_team_id));
    if (Array.isArray(booking?.additional_team_ids)) {
        booking.additional_team_ids.forEach((id) => {
            if (id) ids.add(Number(id));
        });
    }
    if (Array.isArray(booking?.additional_teams)) {
        booking.additional_teams.forEach((tm) => {
            if (tm?.team_id) ids.add(Number(tm.team_id));
        });
    }
    return Array.from(ids);
};

const isBookingOcular = (booking) =>
    Boolean(
        booking?.is_ocular_inspection ||
            Number(booking?.service_id) === 4 ||
            String(booking?.service || "").toLowerCase().includes("ocular"),
    );

const bookingTriggersDisband = (booking) => {
    if (!booking || isBookingOcular(booking)) return false;
    if (booking.temp_team_disband || booking.service_details?.temp_team_disband) return true;
    const extraTechs = Array.isArray(booking.additional_technicians)
        ? booking.additional_technicians
        : Array.isArray(booking.service_details?.additional_technicians)
        ? booking.service_details.additional_technicians
        : [];
    if (extraTechs.length % 2 === 1) return true;
    const allIds = getBookingTechIds(booking);
    return allIds.length >= 3 && allIds.length % 2 === 1;
};

const buildAssignedTechRows = (booking) => {
    if (!booking) return [];
    const rows = [];
    const seen = new Set();

    const pushUnique = (name, badge, tone, userId = null) => {
        const cleanName = String(name || "").trim();
        if (!cleanName) return;
        const key = userId ? `id:${userId}` : `name:${cleanName.toLowerCase()}`;
        const nameKey = `name:${cleanName.toLowerCase()}`;
        if (seen.has(key) || seen.has(nameKey)) return;
        seen.add(key);
        seen.add(nameKey);
        rows.push({ name: cleanName, badge, tone });
    };

    const leadName = booking.lead_technician_name || booking.assigned_tech_name;
    if (leadName) {
        pushUnique(leadName, "Lead", "lead", booking.lead_technician_id || booking.assigned_tech_id);
    }
    if (booking.assistant_technician_name) {
        pushUnique(booking.assistant_technician_name, "Assistant", "assistant", booking.assistant_technician_id);
    }

    if (Array.isArray(booking.assigned_technicians)) {
        booking.assigned_technicians.forEach((t) => {
            pushUnique(t.full_name || t.name, t.team_name || "Technician", "extra", t.user_id);
        });
    }
    if (Array.isArray(booking.additional_teams)) {
        booking.additional_teams.forEach((tm) => {
            if (Array.isArray(tm.members)) {
                tm.members.forEach((m) => {
                    pushUnique(m.full_name || m.name, tm.team_name || "Technician", "extra", m.user_id);
                });
            }
        });
    }
    if (Array.isArray(booking.additional_technicians)) {
        booking.additional_technicians.forEach((t) => {
            pushUnique(t.full_name || t.name, t.team_name || "Technician", "extra", t.user_id);
        });
    }

    return rows;
};

function Bookings({ addToast, onDataChanged, endpoints, readOnly = false, navMeta = null, defaultTab = "All" }) {
    const { auth } = usePage().props;
    const currentUser = auth?.user;
    const roleId = Number(currentUser?.role_id);
    const isSuperAdmin = roleId === 1;
    const canConfirmCompletion = [1, 2].includes(roleId);
    const ep = endpoints ?? SUPER_ADMIN_ENDPOINTS;
    const initialTab = navMeta?.tab || defaultTab || "All";
    const [tab, setTab] = useState(initialTab);

    useEffect(() => {
        const nextTab = navMeta?.tab || defaultTab || "All";
        setTab(nextTab);
    }, [navMeta?.tab, defaultTab]);
    const [bookings, setBookings] = useState([]);
    const [technicians, setTechnicians] = useState([]);
    const [adminAssistants, setAdminAssistants] = useState([]);
    const [unitOrders, setUnitOrders] = useState([]);
    const [teams, setTeams] = useState([]);
    const [scheduleConfig, setScheduleConfig] = useState(null);
    const [loading, setLoading] = useState(true);

    // Deliver & Install Scheduling Modal State
    const [scheduleOrderModal, setScheduleOrderModal] = useState(null);
    const [scheduleOrderForm, setScheduleOrderForm] = useState({
        scheduled_date: "",
        preferred_time: "08:00",
        lead_technician_id: "",
        assistant_technician_id: "",
        additional_technician_ids: [],
        delivery_fee: "500",
        override_unavailable: false,
        override_reason: "",
        notes: "",
    });
    const [schedulingOrder, setSchedulingOrder] = useState(false);

    // Staff Reschedule Booking Modal State
    const [rescheduleModal, setRescheduleModal] = useState(null);
    const [rescheduleForm, setRescheduleForm] = useState({
        scheduled_date: "",
        preferred_time: "08:00",
        reason: "",
        override_unavailable: false,
        override_reason: "",
    });
    const [rescheduling, setRescheduling] = useState(false);
    const [assigning, setAssigning] = useState(false);
    const [completing, setCompleting] = useState(false);
    const [approveModal, setApproveModal] = useState(null);
    const [completeModal, setCompleteModal] = useState(null);
    const [purchaseReceiptFile, setPurchaseReceiptFile] = useState(null);
    const [purchaseReceiptPreview, setPurchaseReceiptPreview] = useState("");
    const [confirmOrderModal, setConfirmOrderModal] = useState(null);
    const [confirmOrderForm, setConfirmOrderForm] = useState({ delivery_fee: "", notes: "" });
    const [confirmOrderReceiptFile, setConfirmOrderReceiptFile] = useState(null);
    const [confirmOrderReceiptPreview, setConfirmOrderReceiptPreview] = useState("");
    const [confirmingOrder, setConfirmingOrder] = useState(false);
    const [assignment, setAssignment] = useState({
        booking_status: "Approved",
        assign_mode: "individual", // "individual" | "team"
        assigned_team_id: "",
        lead_technician_id: "",
        assistant_technician_id: "",
        additional_team_ids: [],
        additional_technician_ids: [],
        ocular_personnel_ids: [],
        manager_note: "",
    });
    const [techSearchQuery, setTechSearchQuery] = useState("");
    const [showSupportTechPicker, setShowSupportTechPicker] = useState(false);
    const [receiptLightbox, setReceiptLightbox] = useState(null);
    const [completionForm, setCompletionForm] = useState({
        requested_by_name: "",
        payment_verified: true,
        amount_turned_over: "",
        verification_notes: "",
    });
    const [invalidModal, setInvalidModal] = useState(false);
    const [invalidReason, setInvalidReason] = useState("");
    const [invalidating, setInvalidating] = useState(false);

    const [failedReviewModal, setFailedReviewModal] = useState(null);
    const [failedInvalidReason, setFailedInvalidReason] = useState("");
    const [reviewingFailed, setReviewingFailed] = useState(false);

    const [reportModal, setReportModal] = useState(null);
    const [reportForm, setReportForm] = useState({ subject: "", elaboration: "" });
    const [reportConfirmModal, setReportConfirmModal] = useState(false);
    const [reportingSubmitting, setReportingSubmitting] = useState(false);
    const [reviewReportModal, setReviewReportModal] = useState(null);
    const [confirmingReportReview, setConfirmingReportReview] = useState(false);

    const [clientPanel, setClientPanel] = useState(null);
    const [disabledDatesModal, setDisabledDatesModal] = useState(false);
    const [disabledDatesList, setDisabledDatesList] = useState([]);
    const [loadingDisabledDates, setLoadingDisabledDates] = useState(false);
    const [disabledDateForm, setDisabledDateForm] = useState({ date: "", reason: "" });
    const [savingDisabledDate, setSavingDisabledDate] = useState(false);

    const fetchDisabledDates = useCallback(async () => {
        if (!ep.disabledDates) return;
        setLoadingDisabledDates(true);
        try {
            const { data } = await window.axios.get(ep.disabledDates);
            setDisabledDatesList(Array.isArray(data?.data) ? data.data : []);
        } catch (error) {
            // ignore
        } finally {
            setLoadingDisabledDates(false);
        }
    }, [ep.disabledDates]);

    const handleAddDisabledDate = async (e) => {
        e.preventDefault();
        if (!disabledDateForm.date) {
            addToast("Please select a date.", "error");
            return;
        }
        setSavingDisabledDate(true);
        try {
            const epStore = ep.storeDisabledDate || ep.disabledDates;
            const { data } = await window.axios.post(epStore, {
                disabled_date: disabledDateForm.date,
                reason: disabledDateForm.reason.trim(),
            });
            addToast(data?.message || "Date disabled for bookings.");
            setDisabledDateForm({ date: "", reason: "" });
            fetchDisabledDates();
            onDataChanged?.();
        } catch (error) {
            addToast(extractErrorMessage(error, "Failed to disable date."), "error");
        } finally {
            setSavingDisabledDate(false);
        }
    };

    const handleRemoveDisabledDate = async (id) => {
        try {
            const epDel = ep.deleteDisabledDate ? ep.deleteDisabledDate(id) : `/api/manager/disabled-dates/${id}`;
            const { data } = await window.axios.delete(epDel);
            addToast(data?.message || "Date re-enabled for bookings.");
            fetchDisabledDates();
            onDataChanged?.();
        } catch (error) {
            addToast(extractErrorMessage(error, "Failed to re-enable date."), "error");
        }
    };

    const fetchBookings = useCallback(
        async (showLoader = true) => {
            if (showLoader) {
                setLoading(true);
            }

            try {
                const { data } = await window.axios.get(ep.bookings);
                setBookings(Array.isArray(data?.data) ? data.data : []);
                setTechnicians(
                    Array.isArray(data?.technicians) ? data.technicians : [],
                );
                setAdminAssistants(
                    Array.isArray(data?.admin_assistants) ? data.admin_assistants : [],
                );
                setUnitOrders(
                    Array.isArray(data?.unit_orders) ? data.unit_orders : [],
                );
                setScheduleConfig(data?.schedule_config || null);
                if (Array.isArray(data?.teams)) {
                    setTeams(data.teams);
                } else if (ep.teams) {
                    try {
                        const teamsRes = await window.axios.get(ep.teams);
                        setTeams(Array.isArray(teamsRes.data?.data) ? teamsRes.data.data : []);
                    } catch {
                        // ignore teams error
                    }
                }
            } catch (error) {
                addToast(
                    extractErrorMessage(error, "Unable to load bookings."),
                    "error",
                );
            } finally {
                setLoading(false);
            }
        },
        [addToast, ep],
    );

    useEffect(() => {
        fetchBookings();
    }, [fetchBookings]);

    const scheduleSlots = useMemo(
        () => resolveScheduleSlots(scheduleConfig),
        [scheduleConfig],
    );

    const openScheduleOrderModal = (ord) => {
        setScheduleOrderModal(ord);
        setScheduleOrderForm({
            scheduled_date: "",
            preferred_time: "08:00",
            lead_technician_id: ord.ocular_lead_technician_id
                ? String(ord.ocular_lead_technician_id)
                : "",
            assistant_technician_id: "",
            additional_technician_ids: [],
            delivery_fee: String(
                Number(ord.delivery_fee || 0) > 0 ? Number(ord.delivery_fee) : 500,
            ),
            override_unavailable: false,
            override_reason: "",
            notes: "",
        });
    };

    const handleScheduleOrderSubmit = async (e) => {
        e?.preventDefault?.();
        if (!scheduleOrderModal?.order_id || !ep.scheduleUnitOrderInstallation) return;
        if (!scheduleOrderForm.scheduled_date) {
            addToast("Select an installation date.", "error");
            return;
        }
        if (!scheduleOrderForm.lead_technician_id) {
            addToast("Select a Lead Technician.", "error");
            return;
        }
        if (scheduleOrderForm.override_unavailable && !scheduleOrderForm.override_reason.trim()) {
            addToast("Enter a brief override reason.", "error");
            return;
        }
        setSchedulingOrder(true);
        try {
            const payload = {
                scheduled_date: scheduleOrderForm.scheduled_date,
                preferred_time: scheduleOrderForm.preferred_time || "08:00",
                lead_technician_id: Number(scheduleOrderForm.lead_technician_id),
                assistant_technician_id: scheduleOrderForm.assistant_technician_id
                    ? Number(scheduleOrderForm.assistant_technician_id)
                    : null,
                additional_technician_ids: (
                    scheduleOrderForm.additional_technician_ids || []
                )
                    .map(Number)
                    .filter(
                        (id) =>
                            id > 0 &&
                            id !== Number(scheduleOrderForm.lead_technician_id) &&
                            id !== Number(scheduleOrderForm.assistant_technician_id || 0),
                    ),
                delivery_fee:
                    scheduleOrderForm.delivery_fee !== ""
                        ? Number(scheduleOrderForm.delivery_fee)
                        : null,
                override_unavailable: Boolean(scheduleOrderForm.override_unavailable),
                override_reason: scheduleOrderForm.override_unavailable
                    ? scheduleOrderForm.override_reason.trim()
                    : null,
                notes: scheduleOrderForm.notes.trim() || null,
            };
            const { data } = await window.axios.post(
                ep.scheduleUnitOrderInstallation(scheduleOrderModal.order_id),
                payload,
            );
            addToast(data?.message || "Deliver & Install scheduled.");
            setScheduleOrderModal(null);
            await fetchBookings(false);
            onDataChanged?.();
        } catch (error) {
            addToast(
                extractErrorMessage(error, "Failed to schedule Deliver & Install."),
                "error",
            );
        } finally {
            setSchedulingOrder(false);
        }
    };

    const openRescheduleModal = (booking) => {
        const curYmd = booking?.scheduled_date ? toLocalYmd(booking.scheduled_date) : "";
        let curTime24 = "08:00";
        if (booking?.scheduled_date) {
            const d = new Date(booking.scheduled_date);
            if (!Number.isNaN(d.getTime())) {
                const hh = String(d.getHours()).padStart(2, "0");
                const mm = String(d.getMinutes()).padStart(2, "0");
                const candidate = `${hh}:${mm}`;
                if (scheduleSlots.allSlots.some((s) => s.time === candidate)) {
                    curTime24 = candidate;
                }
            }
        }
        setRescheduleModal(booking);
        setRescheduleForm({
            scheduled_date: curYmd || "",
            preferred_time: curTime24,
            reason: "",
            override_unavailable: false,
            override_reason: "",
        });
    };

    const handleRescheduleSubmit = async (e) => {
        e?.preventDefault?.();
        if (!rescheduleModal?.booking_id || !ep.rescheduleBooking) return;
        if (!rescheduleForm.scheduled_date) {
            addToast("Select a new date.", "error");
            return;
        }
        if (rescheduleForm.override_unavailable && !rescheduleForm.override_reason.trim()) {
            addToast("Enter a brief override reason.", "error");
            return;
        }
        setRescheduling(true);
        try {
            const { data } = await window.axios.patch(
                ep.rescheduleBooking(rescheduleModal.booking_id),
                {
                    scheduled_date: rescheduleForm.scheduled_date,
                    preferred_time: rescheduleForm.preferred_time || "08:00",
                    reason: rescheduleForm.reason.trim() || null,
                    override_unavailable: Boolean(rescheduleForm.override_unavailable),
                    override_reason: rescheduleForm.override_unavailable
                        ? rescheduleForm.override_reason.trim()
                        : null,
                },
            );
            addToast(data?.message || "Booking rescheduled.");
            setRescheduleModal(null);
            await fetchBookings(false);
            onDataChanged?.();
        } catch (error) {
            addToast(
                extractErrorMessage(error, "Failed to reschedule booking."),
                "error",
            );
        } finally {
            setRescheduling(false);
        }
    };

    const filtered = useMemo(
        () =>
            tab === "All"
                ? bookings
                : tab === "Pending"
                ? bookings.filter((booking) =>
                      ["Pending", "Payment Incomplete", "Reschedule Notice"].includes(
                          booking.booking_status,
                      ),
                  )
                : tab === "Completed"
                ? bookings.filter((booking) =>
                      ["Partially Completed", "Completed"].includes(
                          booking.booking_status,
                      ),
                  )
                : bookings.filter((booking) => booking.booking_status === tab),
        [bookings, tab],
    );

    const clientHistory = useMemo(() => {
        if (!clientPanel) {
            return [];
        }

        return bookings.filter(
            (booking) =>
                booking.client_id === clientPanel.client_id &&
                booking.booking_id !== clientPanel.booking_id,
        );
    }, [bookings, clientPanel]);

    const openAssignmentModal = (booking) => {
        const isOcular = isBookingOcular(booking);
        const existingOcularIds = Array.isArray(booking.ocular_personnel)
            ? booking.ocular_personnel.map((p) => Number(p.user_id)).filter(Boolean)
            : [];

        const bookingDateYmd = booking.scheduled_date ? toLocalYmd(booking.scheduled_date) : null;
        const isDateDisbanded = Boolean(
            bookingDateYmd &&
                bookings.some((b) => {
                    if (b.booking_id === booking.booking_id) return false;
                    if (["Cancelled", "Pending", "Payment Incomplete", "Reschedule Notice"].includes(b.booking_status)) return false;
                    const bYmd = b.scheduled_date ? toLocalYmd(b.scheduled_date) : null;
                    return bYmd === bookingDateYmd && bookingTriggersDisband(b);
                }),
        );

        const existingAdditionalTeamIds = Array.isArray(booking.additional_team_ids) && booking.additional_team_ids.length > 0
            ? booking.additional_team_ids.map((id) => String(id))
            : Array.isArray(booking.additional_teams)
            ? booking.additional_teams.map((tm) => String(tm.team_id)).filter(Boolean)
            : [];

        const existingAdditionalTechIds = Array.isArray(booking.additional_technicians)
            ? booking.additional_technicians.map((t) => String(t.user_id)).filter(Boolean)
            : [];

        const isSelfOdd = existingAdditionalTechIds.length % 2 === 1;
        const forceIndividual = isDateDisbanded || isSelfOdd || Boolean(booking.temp_team_disband);

        setApproveModal({ ...booking, is_ocular_inspection: isOcular });
        setTechSearchQuery("");
        setShowSupportTechPicker(existingAdditionalTechIds.length > 0);
        const defaultToTeamMode =
            !forceIndividual &&
            teams.length > 0 &&
            (Boolean(booking.assigned_team_id) || (!booking.lead_technician_id && !booking.assigned_tech_id));
        setAssignment({
            booking_status: isOcular
                ? (booking.booking_status === "Reschedule Notice" ? "Reschedule Notice" : "Approved")
                : (["Payment Incomplete", "Reschedule Notice"].includes(booking.booking_status)
                    ? booking.booking_status
                    : "Approved"),
            assign_mode: defaultToTeamMode ? "team" : "individual",
            assigned_team_id: !forceIndividual && booking.assigned_team_id ? String(booking.assigned_team_id) : "",
            lead_technician_id: booking.lead_technician_id
                ? String(booking.lead_technician_id)
                : (booking.assigned_tech_id ? String(booking.assigned_tech_id) : ""),
            assistant_technician_id: booking.assistant_technician_id
                ? String(booking.assistant_technician_id)
                : "",
            additional_team_ids: forceIndividual ? [] : existingAdditionalTeamIds,
            additional_technician_ids: existingAdditionalTechIds,
            ocular_personnel_ids: existingOcularIds,
            manager_note: "",
        });
    };

    const openCompleteModal = (booking) => {
        const turnover = booking.payment_turnover || booking.service_details?.payment_turnover || {};
        setCompleteModal(booking);
        setPurchaseReceiptFile(null);
        setPurchaseReceiptPreview("");
        setInvalidModal(false);
        setInvalidReason("");
        setCompletionForm({
            requested_by_name: booking.requested_by_name || booking.service_details?.requested_by_name || booking.client_name || "",
            payment_verified: true,
            amount_turned_over: turnover.net_collected !== undefined ? String(turnover.net_collected) : "",
            verification_notes: "",
        });
    };

    const handleInvalidateTurnover = async () => {
        if (invalidating || !completeModal) return;
        if (!invalidReason.trim()) {
            addToast("Please enter the reason why the turnover is invalid.", "error");
            return;
        }
        setInvalidating(true);
        try {
            const endpoint = ep.invalidateTurnover
                ? ep.invalidateTurnover(completeModal.booking_id)
                : `/manager/bookings/${completeModal.booking_id}/invalidate-turnover`;
            const { data } = await window.axios.patch(endpoint, {
                invalid_reason: invalidReason.trim(),
            });
            addToast(data?.message || `Turnover for Booking #${completeModal.booking_id} marked as Invalid.`);
            setInvalidModal(false);
            setCompleteModal(null);
            setInvalidReason("");
            await fetchBookings(false);
            onDataChanged?.();
        } catch (error) {
            addToast(extractErrorMessage(error, "Unable to mark turnover as invalid."), "error");
        } finally {
            setInvalidating(false);
        }
    };

    const openFailedReviewModal = (booking) => {
        setFailedReviewModal(booking);
        setFailedInvalidReason("");
    };

    const handleReviewFailedBooking = async (decision) => {
        if (reviewingFailed || !failedReviewModal) return;
        if (decision === "invalid" && failedInvalidReason.trim().length < 3) {
            addToast("Please enter a reason why the failed booking report is invalid.", "error");
            return;
        }
        setReviewingFailed(true);
        try {
            const endpoint = ep.reviewFailedBooking
                ? ep.reviewFailedBooking(failedReviewModal.booking_id)
                : `/manager/bookings/${failedReviewModal.booking_id}/failed-booking/review`;
            const { data } = await window.axios.post(endpoint, {
                decision,
                invalid_reason: decision === "invalid" ? failedInvalidReason.trim() : undefined,
            });
            addToast(
                data?.message ||
                    (decision === "valid"
                        ? "Failed booking marked Valid and booking cancelled."
                        : "Failed booking marked Invalid and technician notified.")
            );
            setFailedReviewModal(null);
            setFailedInvalidReason("");
            await fetchBookings(false);
            onDataChanged?.();
        } catch (error) {
            addToast(extractErrorMessage(error, "Unable to process failed booking review."), "error");
        } finally {
            setReviewingFailed(false);
        }
    };

    const openReportModal = (booking) => {
        setReportModal(booking);
        setReportForm({ subject: "", elaboration: "" });
        setReportConfirmModal(false);
    };

    const handleReportSubmitConfirm = async () => {
        if (reportingSubmitting || !reportModal) return;
        setReportingSubmitting(true);
        try {
            const endpoint = ep.reportBooking
                ? ep.reportBooking(reportModal.booking_id)
                : `/manager/bookings/${reportModal.booking_id}/report`;
            const { data } = await window.axios.post(endpoint, {
                subject: reportForm.subject.trim(),
                details: reportForm.elaboration.trim(),
            });
            addToast(data?.message || "Report submitted to Super Admin.");
            setReportConfirmModal(false);
            setReportModal(null);
            setReportForm({ subject: "", elaboration: "" });
            await fetchBookings(false);
            onDataChanged?.();
        } catch (error) {
            addToast(extractErrorMessage(error, "Unable to submit report."), "error");
        } finally {
            setReportingSubmitting(false);
        }
    };

    const handleConfirmReportReview = async () => {
        if (confirmingReportReview || !reviewReportModal) return;
        setConfirmingReportReview(true);
        try {
            const endpoint = ep.confirmReportReview
                ? ep.confirmReportReview(reviewReportModal.booking_id)
                : `/super-admin/bookings/${reviewReportModal.booking_id}/report/confirm`;
            const { data } = await window.axios.post(endpoint);
            addToast(data?.message || "Report review confirmed.");
            setReviewReportModal(null);
            await fetchBookings(false);
            onDataChanged?.();
        } catch (error) {
            addToast(extractErrorMessage(error, "Unable to confirm report review."), "error");
        } finally {
            setConfirmingReportReview(false);
        }
    };

    const handleSwapRoles = () => {
        setAssignment((prev) => ({
            ...prev,
            lead_technician_id: prev.assistant_technician_id,
            assistant_technician_id: prev.lead_technician_id,
        }));
    };

    const handleAssign = async () => {
        if (assigning || !approveModal) {
            return;
        }

        const isOcular = Boolean(approveModal.is_ocular_inspection);
        const rawAdditionalTeams = Array.isArray(assignment.additional_team_ids) ? assignment.additional_team_ids : [];
        const rawAdditionalTechs = Array.isArray(assignment.additional_technician_ids) ? assignment.additional_technician_ids : [];
        const selectedAdditionalTeamIds = rawAdditionalTeams.map((id) => Number(id)).filter(Boolean);
        const selectedAdditionalTechIds = rawAdditionalTechs.map((id) => Number(id)).filter(Boolean);

        if (assignment.booking_status === "Approved") {
            if (isOcular) {
                const count = Array.isArray(assignment.ocular_personnel_ids) ? assignment.ocular_personnel_ids.length : 0;
                if (count < 1 || count > 4) {
                    addToast("Please assign between 1 and 4 personnel (Technician or Admin Assistant) for Ocular Inspection.", "error");
                    return;
                }
            } else {
                if (assignment.assign_mode === "team") {
                    if (!assignment.assigned_team_id && (!assignment.lead_technician_id || !assignment.assistant_technician_id)) {
                        addToast("Please select a formed team with at least two technicians.", "error");
                        return;
                    }
                } else {
                    if (!assignment.lead_technician_id || !assignment.assistant_technician_id) {
                        addToast("Please select both a Lead Technician and an Assistant Technician.", "error");
                        return;
                    }
                    if (assignment.lead_technician_id === assignment.assistant_technician_id) {
                        addToast("The Lead and Assistant must be two different technicians.", "error");
                        return;
                    }
                }

                if (rawAdditionalTeams.some((v) => !v) || rawAdditionalTechs.some((v) => !v)) {
                    addToast("Please select an option for each added team/technician row or remove it.", "error");
                    return;
                }
            }
        }

        setAssigning(true);

        try {
            const payload = {
                booking_status: assignment.booking_status,
                manager_note: assignment.manager_note?.trim() || null,
            };

            if (assignment.booking_status === "Approved") {
                if (isOcular) {
                    payload.ocular_personnel_ids = assignment.ocular_personnel_ids.map(Number);
                } else {
                    const isOddExtra = selectedAdditionalTechIds.length % 2 === 1;
                    if (!isOddExtra && assignment.assign_mode === "team" && assignment.assigned_team_id) {
                        payload.assigned_team_id = Number(assignment.assigned_team_id);
                    }
                    if (assignment.lead_technician_id) {
                        payload.lead_technician_id = Number(assignment.lead_technician_id);
                    }
                    if (assignment.assistant_technician_id) {
                        payload.assistant_technician_id = Number(assignment.assistant_technician_id);
                    }
                    if (!isOddExtra && selectedAdditionalTeamIds.length > 0) {
                        payload.additional_team_ids = selectedAdditionalTeamIds;
                    }
                    if (selectedAdditionalTechIds.length > 0) {
                        payload.additional_technician_ids = selectedAdditionalTechIds;
                    }
                }
            }

            const { data } = await window.axios.patch(
                ep.approveBooking(approveModal.booking_id),
                payload,
            );

            addToast(data?.message || "Booking updated successfully.");
            setApproveModal(null);
            await fetchBookings(false);
            onDataChanged?.();
        } catch (error) {
            addToast(
                extractErrorMessage(error, "Unable to update the booking."),
                "error",
            );
        } finally {
            setAssigning(false);
        }
    };

    const handleCompleteBooking = async () => {
        if (completing || !completeModal) return;
        const turnover = completeModal.payment_turnover || completeModal.service_details?.payment_turnover || {};
        const reqByName = (completionForm.requested_by_name || completeModal.client_name || "Customer").trim();
        const amountVal = completionForm.amount_turned_over !== ""
            ? Number(completionForm.amount_turned_over)
            : (turnover.net_collected !== undefined ? Number(turnover.net_collected) : null);

        setCompleting(true);
        try {
            const completeEndpoint = ep.completeBooking ? ep.completeBooking(completeModal.booking_id) : `/manager/bookings/${completeModal.booking_id}/complete`;
            const res = await window.axios.patch(completeEndpoint, {
                requested_by_name: reqByName,
                payment_verified: 1,
                amount_turned_over: amountVal,
                verification_notes: completionForm.verification_notes.trim() || null,
            });
            addToast(res.data?.message || `Booking #${completeModal.booking_id} confirmed and declared completed!`);
            setCompleteModal(null);
            await fetchBookings(false);
            onDataChanged?.();
        } catch (error) {
            addToast(
                extractErrorMessage(error, "Unable to complete booking."),
                "error",
            );
        } finally {
            setCompleting(false);
        }
    };

    const openConfirmOrderModal = (order) => {
        setConfirmOrderModal(order);
        setConfirmOrderForm({
            delivery_fee: order.fulfillment_type === "delivery" ? String(order.delivery_fee || 500) : "0",
            notes: "",
        });
        setConfirmOrderReceiptFile(null);
        setConfirmOrderReceiptPreview("");
    };

    const handleConfirmStandaloneOrder = async (e) => {
        e?.preventDefault();
        if (confirmingOrder || !confirmOrderModal) return;
        if (!confirmOrderReceiptFile) {
            addToast("Please upload a picture of the unit purchase receipt.", "error");
            return;
        }
        setConfirmingOrder(true);
        try {
            const fd = new FormData();
            fd.append("purchase_receipt_image", confirmOrderReceiptFile);
            if (confirmOrderModal.fulfillment_type === "delivery") {
                fd.append("delivery_fee", String(Number(confirmOrderForm.delivery_fee || 0)));
            }
            if (confirmOrderForm.notes.trim()) {
                fd.append("notes", confirmOrderForm.notes.trim());
            }
            const url = ep.confirmUnitOrder
                ? ep.confirmUnitOrder(confirmOrderModal.order_id)
                : `/manager/unit-orders/${confirmOrderModal.order_id}/confirm`;
            const { data } = await window.axios.post(url, fd, {
                headers: { "Content-Type": "multipart/form-data" },
            });
            addToast(data?.message || "AC unit purchase confirmed!");
            setConfirmOrderModal(null);
            setConfirmOrderReceiptFile(null);
            setConfirmOrderReceiptPreview("");
            await fetchBookings(false);
            onDataChanged?.();
        } catch (error) {
            addToast(extractErrorMessage(error, "Unable to confirm AC unit order."), "error");
        } finally {
            setConfirmingOrder(false);
        }
    };

    return (
        <div style={{ animation: "fadeInUp 0.25s ease" }}>
            <div className="page-header">
                <div>
                    <h1 className="page-title font-display">
                        Bookings Management
                    </h1>
                    <p className="page-subtitle">
                        Review, approve, assign, and track live service bookings
                    </p>
                </div>
                <div style={{ display: "flex", gap: 8, alignItems: "center" }}>
                    <button
                        className="btn-secondary"
                        onClick={() => {
                            setDisabledDatesModal(true);
                            fetchDisabledDates();
                        }}
                        style={{ display: "inline-flex", alignItems: "center", gap: 6 }}
                    >
                        <CalendarIcon size={14} color="#4B5563" />
                        <span>Disabled Dates</span>
                    </button>
                    <span
                        style={{
                            fontSize: 12,
                            color: "#9CA3AF",
                            background: "#F5F7FA",
                            border: "1px solid #E5E7EB",
                            padding: "5px 12px",
                            borderRadius: 8,
                        }}
                    >
                        {
                            bookings.filter(
                                (booking) => booking.booking_status === "Pending",
                            ).length
                        }{" "}
                        pending
                    </span>
                    <button className="btn-secondary" onClick={() => fetchBookings()}>
                        Refresh
                    </button>
                </div>
            </div>

            <div
                className="tab-bar"
                style={{ marginBottom: 20, display: "inline-flex" }}
            >
                {tabs.map((currentTab) => {
                    const count =
                        currentTab === "All"
                            ? bookings.length
                            : currentTab === "Pending"
                            ? bookings.filter((booking) =>
                                  ["Pending", "Payment Incomplete", "Reschedule Notice"].includes(
                                      booking.booking_status,
                                  ),
                              ).length
                            : currentTab === "Completed"
                            ? bookings.filter((booking) =>
                                  ["Partially Completed", "Completed"].includes(
                                      booking.booking_status,
                                  ),
                              ).length
                            : bookings.filter(
                                (booking) =>
                                    booking.booking_status === currentTab,
                            ).length;

                    return (
                        <button
                            key={currentTab}
                            className={`tab-item ${tab === currentTab ? "active" : ""}`}
                            onClick={() => setTab(currentTab)}
                        >
                            {currentTab}
                            <span
                                style={{
                                    marginLeft: 6,
                                    fontSize: 10,
                                    color:
                                        tab === currentTab
                                            ? "#3F7DFF"
                                            : "#9CA3AF",
                                }}
                            >
                                {count}
                            </span>
                        </button>
                    );
                })}
            </div>

            {(() => {
                const awaitingInstallOrders = unitOrders.filter(
                    (o) => o.order_status === "Awaiting Installation Schedule",
                );
                if (awaitingInstallOrders.length === 0) return null;
                return (
                    <div className="card" style={{ padding: 18, marginBottom: 16, borderLeft: "4px solid #0284C7" }}>
                        <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: 10 }}>
                            <p className="section-label" style={{ margin: 0 }}>
                                Awaiting Deliver &amp; Install Schedule ({awaitingInstallOrders.length})
                            </p>
                        </div>
                        <div style={{ display: "flex", flexDirection: "column", gap: 8 }}>
                            {awaitingInstallOrders.map((ord) => (
                                <div
                                    key={ord.order_id}
                                    style={{
                                        display: "flex",
                                        justifyContent: "space-between",
                                        alignItems: "center",
                                        flexWrap: "wrap",
                                        gap: 10,
                                        padding: "10px 14px",
                                        borderRadius: 10,
                                        background: "#F0F9FF",
                                        border: "1px solid #BAE6FD",
                                        fontSize: 12,
                                    }}
                                >
                                    <div>
                                        <span style={{ fontWeight: 700, color: "#1E2F5F" }}>
                                            Order #{ord.order_id} · {ord.customer_name || "Customer"}
                                        </span>
                                        <span style={{ marginLeft: 8, padding: "2px 8px", borderRadius: 6, background: "#E0F2FE", color: "#0369A1", fontWeight: 700, fontSize: 11 }}>
                                            Deliver &amp; Install
                                        </span>
                                        <div style={{ color: "#475569", marginTop: 3 }}>
                                            <strong>{ord.unit_brand || ord.brand} {ord.unit_model || ord.model}</strong> ({ord.unit_horsepower || ord.horsepower} HP)
                                            {" · "}DP Paid: {formatCurrency(ord.down_payment ?? ord.down_payment_amount)}
                                            {" · "}Balance: <strong>{formatCurrency(ord.remaining_balance ?? ord.remaining_unit_balance)}</strong>
                                            {ord.ocular_lead_technician_name && (
                                                <>
                                                    {" · "}Ocular Tech: <strong style={{ color: "#0369A1" }}>{ord.ocular_lead_technician_name}</strong>
                                                </>
                                            )}
                                        </div>
                                    </div>
                                    {!readOnly && ep.scheduleUnitOrderInstallation && (
                                        <button
                                            type="button"
                                            className="btn-primary"
                                            style={{ padding: "6px 12px", fontSize: 11 }}
                                            onClick={() => openScheduleOrderModal(ord)}
                                        >
                                            Schedule Install
                                        </button>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>
                );
            })()}

            {(() => {
                const pendingStandaloneOrders = unitOrders.filter(
                    (o) =>
                        ["pickup", "delivery"].includes(o.fulfillment_type) &&
                        !["Completed", "Cancelled", "Pending Down Payment Review", "Down Payment Rejected", "Pending Fulfillment Selection"].includes(o.order_status),
                );
                if (pendingStandaloneOrders.length === 0) return null;
                return (
                    <div className="card" style={{ padding: 18, marginBottom: 16, borderLeft: "4px solid #2563EB" }}>
                        <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: 10 }}>
                            <p className="section-label" style={{ margin: 0 }}>
                                AC Unit Pick Up &amp; Delivery Orders ({pendingStandaloneOrders.length})
                            </p>
                        </div>
                        <div style={{ display: "flex", flexDirection: "column", gap: 8 }}>
                            {pendingStandaloneOrders.map((ord) => (
                                <div
                                    key={ord.order_id}
                                    style={{
                                        display: "flex",
                                        justifyContent: "space-between",
                                        alignItems: "center",
                                        flexWrap: "wrap",
                                        gap: 10,
                                        padding: "10px 14px",
                                        borderRadius: 10,
                                        background: "#F8FAFC",
                                        border: "1px solid #E2E8F0",
                                        fontSize: 12,
                                    }}
                                >
                                    <div>
                                        <span style={{ fontWeight: 700, color: "#1E2F5F" }}>
                                            Order #{ord.order_id} · {ord.customer_name || "Customer"}
                                        </span>
                                        <span style={{ marginLeft: 8, padding: "2px 8px", borderRadius: 6, background: "#EFF6FF", color: "#1D4ED8", fontWeight: 700, fontSize: 11 }}>
                                            {ord.fulfillment_type === "pickup" ? "Store Pick Up" : "Delivery"}
                                        </span>
                                        <div style={{ color: "#475569", marginTop: 3 }}>
                                            <strong>{ord.unit_brand} {ord.unit_model}</strong> ({ord.unit_horsepower} HP · {ord.unit_ac_type}) — Price: {formatCurrency(ord.unit_price)} · Down Paid: {formatCurrency(ord.down_payment)} · Balance: <strong>{formatCurrency(ord.remaining_balance)}</strong> ({ord.payment_method})
                                        </div>
                                    </div>
                                    {!readOnly && (
                                        <button
                                            type="button"
                                            className="btn-primary"
                                            style={{ padding: "6px 12px", fontSize: 11 }}
                                            onClick={() => openConfirmOrderModal(ord)}
                                        >
                                            Confirm Receipt &amp; Sale
                                        </button>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>
                );
            })()}

            <div className="card" style={{ padding: 20, marginTop: 16 }}>
                <p className="section-label" style={{ marginBottom: 12 }}>
                    Booking Details — manage assignments and view client records
                </p>

                {loading ? (
                    <div
                        style={{
                            padding: 24,
                            borderRadius: 12,
                            background: "#F9FAFB",
                            color: "#6B7280",
                        }}
                    >
                        Loading bookings...
                    </div>
                ) : filtered.length === 0 ? (
                    <div
                        style={{
                            padding: 24,
                            borderRadius: 12,
                            background: "#F9FAFB",
                            color: "#6B7280",
                        }}
                    >
                        No bookings match the selected tab.
                    </div>
                ) : (
                    <div style={{ overflowX: "auto" }}>
                        <table
                            style={{
                                width: "100%",
                                borderCollapse: "collapse",
                                minWidth: 860,
                            }}
                        >
                            <thead>
                                <tr style={{ background: "#F5F7FA" }}>
                                    {[
                                        "ID",
                                        "Client",
                                        "Service",
                                        "Scheduled",
                                        "Assigned Team & Tech",
                                        "Status",
                                        ...(tab !== "Pending" ? ["Payment"] : []),
                                        "Action",
                                    ].map((heading) => {
                                        const isAction = heading === "Action";
                                        return (
                                            <th
                                                key={heading}
                                                className={isAction ? "sticky-action-col" : ""}
                                                style={{
                                                    padding: "10px 12px",
                                                    textAlign: isAction ? "right" : "left",
                                                    fontSize: 11,
                                                    fontWeight: 600,
                                                    letterSpacing: "0.05em",
                                                    textTransform: "uppercase",
                                                    color: "#6B7280",
                                                    whiteSpace: "nowrap",
                                                    borderBottom: "1px solid #EAECF0",
                                                    ...(isAction
                                                        ? {
                                                              position: "sticky",
                                                              right: 0,
                                                              zIndex: 10,
                                                              background: "#F5F7FA",
                                                          }
                                                        : {}),
                                                }}
                                            >
                                                {heading}
                                            </th>
                                        );
                                    })}
                                </tr>
                            </thead>
                            <tbody>
                                {filtered.map((booking) => {
                                    const canAssign = [
                                        "Pending",
                                        "Payment Incomplete",
                                        "Reschedule Notice",
                                        "Approved",
                                    ].includes(booking.booking_status);
                                    const canReschedule = [
                                        "Pending",
                                        "Approved",
                                        "Dispatched",
                                        "Reschedule Notice",
                                    ].includes(booking.booking_status);
                                    const canComplete = [
                                        "In-Progress",
                                    ].includes(booking.booking_status);
                                    const isCompletedBooking = [
                                        "Partially Completed",
                                        "Completed",
                                    ].includes(booking.booking_status);
                                    const turnover = booking.payment_turnover || booking.service_details?.payment_turnover || null;
                                    const isTurnoverInvalid = Boolean(turnover && (turnover.status === "Invalid" || turnover.is_invalid));
                                    const isTurnoverSubmitted = Boolean(turnover && !isTurnoverInvalid);
                                    const failedBooking = booking.failed_booking || booking.service_details?.failed_booking || null;
                                    const isFailedPending = failedBooking?.status === "Pending Manager Review";
                                    const isFailedInvalid = failedBooking?.status === "Invalid";
                                    const isFailedValid = failedBooking?.status === "Valid";
                                    const managerReports = Array.isArray(booking.manager_reports) ? booking.manager_reports : [];
                                    const unreviewedManagerReportsCount = managerReports.filter((r) => !r?.reviewed_at).length;

                                    return (
                                        <tr
                                            key={booking.booking_id}
                                            style={{
                                                borderTop: "1px solid #F5F7FA",
                                            }}
                                            onMouseEnter={(event) => {
                                                event.currentTarget.style.background =
                                                    "rgba(63,125,255,0.04)";
                                            }}
                                            onMouseLeave={(event) => {
                                                event.currentTarget.style.background =
                                                    "transparent";
                                            }}
                                        >
                                            <td
                                                style={{
                                                    padding: "10px 12px",
                                                    fontSize: 12,
                                                    fontWeight: 600,
                                                    color: "#3F7DFF",
                                                }}
                                            >
                                                #{booking.booking_id}
                                            </td>
                                            <td
                                                style={{
                                                    padding: "10px 12px",
                                                    fontSize: 13,
                                                    color: "#1E2F5F",
                                                }}
                                            >
                                                {booking.client_name}
                                            </td>
                                            <td
                                                style={{
                                                    padding: "10px 12px",
                                                    fontSize: 12,
                                                    color: "#6B7280",
                                                    maxWidth: 200,
                                                    overflow: "hidden",
                                                    textOverflow: "ellipsis",
                                                    whiteSpace: "nowrap",
                                                }}
                                            >
                                                <div>{booking.service}</div>
                                                {booking.ac_unit_order && (
                                                    <span style={{ display: "inline-block", marginTop: 2, fontSize: 10, fontWeight: 700, background: "#EFF6FF", color: "#1D4ED8", padding: "1px 6px", borderRadius: 4 }}>
                                                        Unit Order #{booking.ac_unit_order.order_id}
                                                    </span>
                                                )}
                                            </td>
                                            <td
                                                style={{
                                                    padding: "10px 12px",
                                                    fontSize: 12,
                                                    color: "#9CA3AF",
                                                    whiteSpace: "nowrap",
                                                }}
                                            >
                                                <div>
                                                    {formatDateTime(
                                                        booking.scheduled_date,
                                                    )}
                                                </div>
                                                {booking.booking_status === "Completed" && booking.maintenance_reminder && (
                                                    <MaintenanceReminderCountdown
                                                        reminder={booking.maintenance_reminder}
                                                        variant="table"
                                                    />
                                                )}
                                            </td>
                                            <td
                                                style={{
                                                    padding: "10px 12px",
                                                    fontSize: 12,
                                                }}
                                            >
                                                {booking.is_ocular_inspection && Array.isArray(booking.ocular_personnel) && booking.ocular_personnel.length > 0 ? (
                                                    <div style={{ display: "flex", flexDirection: "column", gap: 3 }}>
                                                        {booking.ocular_personnel.map((person) => {
                                                            const isAdmin =
                                                                Number(person.role_id) === 3 ||
                                                                person.personnel_role === "admin_assistant" ||
                                                                String(person.role_name || person.role || "")
                                                                    .toLowerCase()
                                                                    .includes("admin");
                                                            const displayName = person.name || person.full_name || "Staff";
                                                            return (
                                                                <div key={person.user_id} style={{ display: "flex", alignItems: "center", gap: 6, fontSize: 11, fontWeight: 600, color: "#0E1A33" }}>
                                                                    <UserIcon size={12} color={isAdmin ? "#10213F" : "#2563EB"} />
                                                                    <span>{displayName}</span>
                                                                    <span style={{
                                                                        fontSize: 9,
                                                                        fontWeight: 700,
                                                                        background: isAdmin ? "#F4F7FB" : "#EAF2FF",
                                                                        color: isAdmin ? "#10213F" : "#2563EB",
                                                                        padding: "1px 5px",
                                                                        borderRadius: 4,
                                                                        textTransform: "uppercase",
                                                                    }}>
                                                                        {isAdmin ? "Admin Asst" : "Tech"}
                                                                    </span>
                                                                </div>
                                                            );
                                                        })}
                                                    </div>
                                                ) : booking.lead_technician_name || booking.assigned_tech_name ? (
                                                    <div style={{ display: "flex", flexDirection: "column", gap: 4 }}>
                                                        {buildAssignedTechRows(booking).map((tech, idx) => {
                                                            const isLead = tech.tone === "lead";
                                                            const isAsst = tech.tone === "assistant";
                                                            return (
                                                                <div
                                                                    key={`${tech.name}-${idx}`}
                                                                    style={{
                                                                        display: "flex",
                                                                        alignItems: "center",
                                                                        gap: 6,
                                                                        fontSize: 12,
                                                                        fontWeight: 600,
                                                                        color: isLead ? "#1E40AF" : isAsst ? "#065F46" : "#334155",
                                                                        whiteSpace: "nowrap",
                                                                    }}
                                                                >
                                                                    <UserIcon
                                                                        size={13}
                                                                        color={isLead ? "#2563EB" : isAsst ? "#059669" : "#64748B"}
                                                                    />
                                                                    <span>{tech.name}</span>
                                                                    <span
                                                                        style={{
                                                                            fontSize: 10,
                                                                            fontWeight: 700,
                                                                            background: isLead ? "#DBEAFE" : isAsst ? "#D1FAE5" : "#F1F5F9",
                                                                            color: isLead ? "#1D4ED8" : isAsst ? "#047857" : "#475569",
                                                                            padding: "1px 6px",
                                                                            borderRadius: 5,
                                                                        }}
                                                                    >
                                                                        {tech.badge}
                                                                    </span>
                                                                </div>
                                                            );
                                                        })}
                                                    </div>
                                                ) : booking.booking_status === "Cancelled" ? (
                                                    <span style={{ color: "#64748B", fontWeight: 600, fontSize: 11, background: "#F1F5F9", padding: "2px 8px", borderRadius: 6 }}>
                                                        Unassigned
                                                    </span>
                                                ) : (
                                                    <span style={{ color: "#D97706", fontWeight: 600, fontSize: 11, background: "#FEF3C7", padding: "2px 8px", borderRadius: 6 }}>
                                                        Awaiting Assignment
                                                    </span>
                                                )}
                                            </td>
                                            <td style={{ padding: "10px 12px" }}>
                                                <div style={{ display: "flex", flexDirection: "column", gap: 4, alignItems: "flex-start" }}>
                                                    <StatusBadge
                                                        status={booking.booking_status}
                                                    />
                                                    {!booking.is_ocular_inspection && booking.quotation_status && (
                                                        <span
                                                            style={{
                                                                fontSize: 10,
                                                                fontWeight: 700,
                                                                padding: "1px 6px",
                                                                borderRadius: 6,
                                                                border: "1px solid",
                                                                background: String(booking.quotation_status).startsWith("Signed by ") || booking.quotation_status === "Accepted"
                                                                    ? "#ECFDF5"
                                                                    : ["Declined", "Customer Refused to Sign"].includes(booking.quotation_status)
                                                                    ? "#FEF2F2"
                                                                    : "#FFFBEB",
                                                                color: String(booking.quotation_status).startsWith("Signed by ") || booking.quotation_status === "Accepted"
                                                                    ? "#065F46"
                                                                    : ["Declined", "Customer Refused to Sign"].includes(booking.quotation_status)
                                                                    ? "#DC2626"
                                                                    : "#B45309",
                                                                borderColor: String(booking.quotation_status).startsWith("Signed by ") || booking.quotation_status === "Accepted"
                                                                    ? "#A7F3D0"
                                                                    : ["Declined", "Customer Refused to Sign"].includes(booking.quotation_status)
                                                                    ? "#FECACA"
                                                                    : "#FDE68A",
                                                            }}
                                                        >
                                                            Quotation: {booking.quotation_status}
                                                        </span>
                                                    )}
                                                    {isFailedPending && (
                                                        <span style={{ fontSize: 10, fontWeight: 700, background: "#FEF2F2", color: "#DC2626", border: "1px solid #FECACA", padding: "1px 6px", borderRadius: 6 }}>
                                                            Failed Booking Report Pending
                                                        </span>
                                                    )}
                                                    {isFailedInvalid && (
                                                        <span style={{ fontSize: 10, fontWeight: 700, background: "#FFFBEB", color: "#B45309", border: "1px solid #FDE68A", padding: "1px 6px", borderRadius: 6 }}>
                                                            Failed Report Invalidated
                                                        </span>
                                                    )}
                                                    {booking.booking_status === "Cancelled" && !booking.is_ocular_inspection && (isFailedValid || booking.service_details?.booking_fee_forfeited) && (
                                                        <span style={{ fontSize: 10, fontWeight: 700, background: "#F8FAFC", color: "#475569", border: "1px solid #CBD5E1", padding: "1px 6px", borderRadius: 6 }}>
                                                            Booking Fee Forfeited
                                                        </span>
                                                    )}
                                                    {canComplete && isTurnoverSubmitted && (
                                                        <span style={{ fontSize: 10, fontWeight: 700, background: "#ECFDF5", color: "#065F46", border: "1px solid #A7F3D0", padding: "1px 6px", borderRadius: 6 }}>
                                                            Turnover Ready
                                                        </span>
                                                    )}
                                                    {canComplete && isTurnoverInvalid && (
                                                        <span style={{ fontSize: 10, fontWeight: 700, background: "#FEF2F2", color: "#DC2626", border: "1px solid #FECACA", padding: "1px 6px", borderRadius: 6 }}>
                                                            Turnover Invalid
                                                        </span>
                                                    )}
                                                    {(booking.booking_status === "Completed" || booking.booking_status === "Partially Completed") && (
                                                        booking.rating != null ? (
                                                            <span style={{ fontSize: 10, fontWeight: 700, background: "#FFFBEB", color: "#B45309", border: "1px solid #FDE68A", padding: "1px 6px", borderRadius: 6, display: "inline-flex", alignItems: "center", gap: 3 }}>
                                                                <span>★</span> {booking.rating}/5 Rated
                                                            </span>
                                                        ) : (
                                                            <span style={{ fontSize: 10, fontWeight: 600, background: "#F1F5F9", color: "#64748B", border: "1px solid #CBD5E1", padding: "1px 6px", borderRadius: 6, display: "inline-flex", alignItems: "center", gap: 3 }}>
                                                                <span>☆</span> Not Rated Yet
                                                            </span>
                                                        )
                                                    )}
                                                </div>
                                            </td>
                                            {tab !== "Pending" && (
                                                <td style={{ padding: "10px 12px" }}>
                                                    <div style={{ display: "flex", flexDirection: "column", gap: 4, alignItems: "flex-start" }}>
                                                        <StatusBadge
                                                            status={
                                                                booking.is_ocular_inspection || booking.is_free_booking
                                                                    ? "Free"
                                                                    : booking.payment_status
                                                            }
                                                        />
                                                        {(booking.turnover_submitted_by_name || turnover?.collected_by_tech_name) && (
                                                            <span style={{ fontSize: 10.5, color: "#475569", fontWeight: 600, lineHeight: 1.25 }}>
                                                                Turnover by{" "}
                                                                <strong style={{ color: "#1E2F5F" }}>
                                                                    {booking.turnover_submitted_by_name || turnover?.collected_by_tech_name}
                                                                </strong>
                                                            </span>
                                                        )}
                                                    </div>
                                                </td>
                                            )}
                                            <td
                                                className="sticky-action-col"
                                                style={{
                                                    padding: "10px 12px",
                                                    position: "sticky",
                                                    right: 0,
                                                    zIndex: 5,
                                                    background: "#FFFFFF",
                                                }}
                                            >
                                                <div
                                                    style={{
                                                        display: "flex",
                                                        gap: 6,
                                                        flexWrap: "nowrap",
                                                        alignItems: "center",
                                                        justifyContent: "flex-end",
                                                    }}
                                                >
                                                    {canAssign && !readOnly && (
                                                        <button
                                                            className="btn-primary"
                                                            style={{
                                                                padding:
                                                                    "5px 10px",
                                                                fontSize: 11,
                                                            }}
                                                            onClick={() =>
                                                                openAssignmentModal(
                                                                    booking,
                                                                )
                                                            }
                                                        >
                                                            Manage
                                                        </button>
                                                    )}
                                                    {canReschedule && !readOnly && ep.rescheduleBooking && (
                                                        <button
                                                            type="button"
                                                            className="btn-secondary"
                                                            style={{
                                                                padding: "5px 9px",
                                                                fontSize: 11,
                                                                whiteSpace: "nowrap",
                                                            }}
                                                            onClick={() => openRescheduleModal(booking)}
                                                        >
                                                            Reschedule
                                                        </button>
                                                    )}
                                                    {canComplete && canConfirmCompletion && ep.reviewFailedBooking && !readOnly && (isFailedPending || isFailedInvalid) && (
                                                        <button
                                                            type="button"
                                                            onClick={() => openFailedReviewModal(booking)}
                                                            style={{
                                                                padding: "5px 10px",
                                                                fontSize: 11,
                                                                borderRadius: 8,
                                                                border: isFailedPending ? "1px solid #FECACA" : "1px solid #FDE68A",
                                                                background: isFailedPending ? "#FEF2F2" : "#FFFBEB",
                                                                color: isFailedPending ? "#DC2626" : "#B45309",
                                                                fontWeight: 700,
                                                                cursor: "pointer",
                                                                whiteSpace: "nowrap",
                                                            }}
                                                        >
                                                            {isFailedPending ? "Review Failed" : "Failed Status"}
                                                        </button>
                                                    )}
                                                    {canComplete && canConfirmCompletion && ep.completeBooking && !readOnly && (
                                                        <button
                                                            className="btn-secondary"
                                                            disabled={!isTurnoverSubmitted}
                                                            title={
                                                                isTurnoverSubmitted
                                                                    ? "Review technician turnover & complete booking"
                                                                    : isTurnoverInvalid
                                                                    ? "Turnover marked Invalid — waiting for technician to resubmit"
                                                                    : "Waiting for technician to submit Turn Over Payment"
                                                            }
                                                            style={{
                                                                padding: "5px 10px",
                                                                fontSize: 11,
                                                                background: isTurnoverSubmitted ? "#ECFDF5" : "#F3F4F6",
                                                                color: isTurnoverSubmitted ? "#065F46" : "#9CA3AF",
                                                                borderColor: isTurnoverSubmitted ? "#A7F3D0" : "#E5E7EB",
                                                                fontWeight: 700,
                                                                cursor: isTurnoverSubmitted ? "pointer" : "not-allowed",
                                                                opacity: isTurnoverSubmitted ? 1 : 0.65,
                                                            }}
                                                            onClick={() => isTurnoverSubmitted && openCompleteModal(booking)}
                                                        >
                                                            Complete
                                                        </button>
                                                    )}
                                                    {isCompletedBooking && canConfirmCompletion && !readOnly && (
                                                        isSuperAdmin ? (
                                                            <button
                                                                type="button"
                                                                title={
                                                                    unreviewedManagerReportsCount > 0
                                                                        ? `Review ${unreviewedManagerReportsCount} new manager report${unreviewedManagerReportsCount > 1 ? "s" : ""}`
                                                                        : "Review manager report"
                                                                }
                                                                onClick={() => setReviewReportModal(booking)}
                                                                style={{
                                                                    display: "inline-flex",
                                                                    alignItems: "center",
                                                                    gap: 5,
                                                                    padding: "5px 10px",
                                                                    borderRadius: 8,
                                                                    border: unreviewedManagerReportsCount > 0 ? "1px solid #FDE68A" : "1px solid #E2E8F0",
                                                                    background: unreviewedManagerReportsCount > 0 ? "#FFFBEB" : "#F8FAFC",
                                                                    color: unreviewedManagerReportsCount > 0 ? "#B45309" : "#64748B",
                                                                    fontSize: 11,
                                                                    fontWeight: 700,
                                                                    cursor: "pointer",
                                                                    whiteSpace: "nowrap",
                                                                    transition: "all 0.15s ease",
                                                                }}
                                                            >
                                                                <FileTextIcon size={12} color={unreviewedManagerReportsCount > 0 ? "#B45309" : "#64748B"} />
                                                                <span>Review Report</span>
                                                                {unreviewedManagerReportsCount > 0 && (
                                                                    <span
                                                                        style={{
                                                                            minWidth: 16,
                                                                            height: 16,
                                                                            padding: "0 4px",
                                                                            borderRadius: 999,
                                                                            background: "#DC2626",
                                                                            color: "#FFFFFF",
                                                                            fontSize: 10,
                                                                            fontWeight: 800,
                                                                            display: "inline-flex",
                                                                            alignItems: "center",
                                                                            justifyContent: "center",
                                                                        }}
                                                                    >
                                                                        {unreviewedManagerReportsCount}
                                                                    </span>
                                                                )}
                                                            </button>
                                                        ) : (
                                                            <button
                                                                type="button"
                                                                title="Report Booking to Super Admin"
                                                                onClick={() => openReportModal(booking)}
                                                                style={{
                                                                    display: "inline-flex",
                                                                    alignItems: "center",
                                                                    justifyContent: "center",
                                                                    padding: "5px 8px",
                                                                    borderRadius: 8,
                                                                    border: "1px solid #FECACA",
                                                                    background: "#FEF2F2",
                                                                    color: "#DC2626",
                                                                    cursor: "pointer",
                                                                    transition: "all 0.15s ease",
                                                                }}
                                                            >
                                                                <ReportFlagIcon size={13} color="#DC2626" />
                                                            </button>
                                                        )
                                                    )}
                                                    <button
                                                        className="btn-secondary"
                                                        style={{
                                                            padding: "5px 10px",
                                                            fontSize: 11,
                                                        }}
                                                        onClick={() =>
                                                            setClientPanel(booking)
                                                        }
                                                    >
                                                        Client
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            {/* Manage Booking Modal (3 Statuses: Approve, Return Payment / Payment Incomplete, Reschedule Notice) */}
            {(() => {
                const isApproveSelected = assignment.booking_status === "Approved";
                const selectedLead = technicians.find((t) => String(t.user_id) === String(assignment.lead_technician_id));
                const selectedAssistant = technicians.find((t) => String(t.user_id) === String(assignment.assistant_technician_id));
                const isBothSelected = Boolean(selectedLead && selectedAssistant && selectedLead.user_id !== selectedAssistant.user_id);

                const modalDateYmd = approveModal?.scheduled_date
                    ? toLocalYmd(approveModal.scheduled_date)
                    : null;
                const isModalDateSunday = modalDateYmd ? isSundayDate(modalDateYmd) : false;

                const otherActiveOnDate = modalDateYmd
                    ? bookings.filter((b) => {
                          if (b.booking_id === approveModal?.booking_id) return false;
                          if (["Cancelled", "Pending", "Payment Incomplete", "Reschedule Notice"].includes(b.booking_status)) return false;
                          const bYmd = b.scheduled_date ? toLocalYmd(b.scheduled_date) : null;
                          return bYmd === modalDateYmd;
                      })
                    : [];

                let otherFixedSlots = 0;
                let otherStandardTechsSum = 0;
                let isDateDisbandedByOtherBooking = false;

                otherActiveOnDate.forEach((b) => {
                    const bTechIds = getBookingTechIds(b);
                    if (isBookingOcular(b) || bTechIds.length === 0) {
                        otherFixedSlots += 1;
                    } else {
                        otherStandardTechsSum += Math.max(2, bTechIds.length);
                        if (bookingTriggersDisband(b)) {
                            isDateDisbandedByOtherBooking = true;
                        }
                    }
                });

                const otherSlotsUsed = otherFixedSlots + Math.ceil(otherStandardTechsSum / 2);

                const getTechDailyCount = (techId) => {
                    if (!modalDateYmd || !techId) return 0;
                    const tid = Number(techId);
                    return otherActiveOnDate.filter((b) => getBookingTechIds(b).includes(tid)).length;
                };

                const getTeamDailyCount = (team) => {
                    if (!modalDateYmd || !team) return 0;
                    const teamIdNum = Number(team.team_id);
                    const memberIds = Array.isArray(team.members)
                        ? team.members.map((m) => Number(m.user_id)).filter(Boolean)
                        : [];
                    return otherActiveOnDate.filter((b) => {
                        if (getBookingTeamIds(b).includes(teamIdNum)) return true;
                        const bTechIds = getBookingTechIds(b);
                        return memberIds.some((mid) => bTechIds.includes(mid));
                    }).length;
                };

                const isOcularModal = Boolean(approveModal?.is_ocular_inspection);
                const selectedOcularIds = Array.isArray(assignment.ocular_personnel_ids) ? assignment.ocular_personnel_ids : [];
                const ocularCountValid = selectedOcularIds.length >= 1 && selectedOcularIds.length <= 4;

                const rawAdditionalTeamRows = Array.isArray(assignment.additional_team_ids) ? assignment.additional_team_ids : [];
                const rawAdditionalTechRows = Array.isArray(assignment.additional_technician_ids) ? assignment.additional_technician_ids : [];
                const selectedAdditionalTeamIds = rawAdditionalTeamRows.map((id) => Number(id)).filter(Boolean);
                const selectedAdditionalTechIds = rawAdditionalTechRows.map((id) => Number(id)).filter(Boolean);

                const selectedAdditionalTeams = selectedAdditionalTeamIds
                    .map((id) => teams.find((t) => Number(t.team_id) === id))
                    .filter(Boolean);

                const additionalTeamMemberIds = selectedAdditionalTeams.flatMap((tm) =>
                    Array.isArray(tm.members) ? tm.members.map((m) => Number(m.user_id)).filter(Boolean) : [],
                );

                const currentSelectedTechIds = Array.from(
                    new Set(
                        [
                            assignment.lead_technician_id ? Number(assignment.lead_technician_id) : null,
                            assignment.assistant_technician_id ? Number(assignment.assistant_technician_id) : null,
                            ...additionalTeamMemberIds,
                            ...selectedAdditionalTechIds,
                        ].filter(Boolean),
                    ),
                );

                const isOddAdditionalSelected =
                    selectedAdditionalTechIds.length % 2 === 1 ||
                    (currentSelectedTechIds.length >= 3 && currentSelectedTechIds.length % 2 === 1);

                const isTeamsDisbandedForDate = isDateDisbandedByOtherBooking || isOddAdditionalSelected;
                const effectiveAssignMode = isTeamsDisbandedForDate ? "individual" : assignment.assign_mode;

                const emptyTeamRows = rawAdditionalTeamRows.filter((v) => !v).length;
                const emptyTechRows = rawAdditionalTechRows.filter((v) => !v).length;
                const currentTechCountForSlot = Math.max(2, currentSelectedTechIds.length);
                const plannedTechCount = Math.max(2, currentSelectedTechIds.length + emptyTeamRows * 2 + emptyTechRows);

                const currentBookingSlots = isOcularModal
                    ? 1
                    : Math.max(
                          1 + (isTeamsDisbandedForDate ? 0 : selectedAdditionalTeamIds.length),
                          Math.ceil(currentTechCountForSlot / 2),
                      );
                const projectedSlotsOnDate = isOcularModal
                    ? otherSlotsUsed + 1
                    : otherFixedSlots + Math.ceil((otherStandardTechsSum + currentTechCountForSlot) / 2);
                const isDateSlotsFull = projectedSlotsOnDate > MAX_DAILY_SLOTS;

                const canAddAnotherTeam =
                    !isTeamsDisbandedForDate &&
                    !isModalDateSunday &&
                    otherFixedSlots + Math.ceil((otherStandardTechsSum + plannedTechCount + 2) / 2) <= MAX_DAILY_SLOTS;

                const canAddAnotherTechnician =
                    !isModalDateSunday &&
                    otherFixedSlots + Math.ceil((otherStandardTechsSum + plannedTechCount + 1) / 2) <= MAX_DAILY_SLOTS &&
                    (plannedTechCount < technicians.length || technicians.length === 0);

                const getTechStatusOnModalDate = (techId) => {
                    if (!modalDateYmd || !techId) return null;
                    const tObj = technicians.find((t) => Number(t.user_id) === Number(techId));
                    return getTechUnavailableStatusOnDate(tObj, modalDateYmd);
                };

                const isDeliverInstallModal = Boolean(
                    approveModal?.service_details?.ac_unit_order_id ||
                        approveModal?.ac_unit_order_id,
                );

                const anySelectedTechBusy = currentSelectedTechIds.some(
                    (tid) => getTechDailyCount(tid) >= MAX_JOBS_PER_TEAM_PER_DAY,
                );
                const selectedUnavailableTechs = (isOcularModal ? selectedOcularIds : currentSelectedTechIds)
                    .map((tid) => {
                        const st = getTechStatusOnModalDate(tid);
                        if (!st) return null;
                        const tObj = technicians.find((t) => Number(t.user_id) === Number(tid));
                        return { name: tObj?.full_name || `Tech #${tid}`, status: st.status };
                    })
                    .filter(Boolean);
                const anySelectedTechUnavailable = selectedUnavailableTechs.length > 0;
                const hasIncompleteAdditional = emptyTeamRows > 0 || emptyTechRows > 0;

                const exceedsDailyLimit =
                    isApproveSelected &&
                    (isOcularModal
                        ? (isDateSlotsFull || isModalDateSunday || anySelectedTechUnavailable)
                        : (anySelectedTechBusy || anySelectedTechUnavailable || isDateSlotsFull || isModalDateSunday));

                const hasValidTechCount = isDeliverInstallModal
                    ? Boolean(assignment.lead_technician_id)
                    : isBothSelected;

                const canConfirmManage = isApproveSelected
                    ? (isOcularModal
                        ? ocularCountValid && !exceedsDailyLimit
                        : hasValidTechCount && !exceedsDailyLimit && !hasIncompleteAdditional)
                    : true;

                // Customer uploaded payment proof(s)
                const rawProofs = Array.isArray(approveModal?.payment_proofs)
                    ? approveModal.payment_proofs.filter((p) => Boolean(p?.receipt_url))
                    : [];
                const primaryReceiptUrl = rawProofs[0]?.receipt_url || approveModal?.payment_receipt_url || null;
                const paymentProofs = rawProofs.length > 0
                    ? rawProofs
                    : primaryReceiptUrl
                    ? [
                          {
                              payment_id: approveModal?.booking_id,
                              payment_type: "Reservation Fee",
                              payment_method: "GCash",
                              payment_status: approveModal?.payment_status,
                              amount_paid: approveModal?.amount_paid,
                              reference_number: approveModal?.reference_number,
                              sender_name: approveModal?.payment_sender_name,
                              sender_number: approveModal?.payment_sender_number,
                              receipt_url: primaryReceiptUrl,
                          },
                      ]
                    : [];

                const handleAddExtraTechnician = () => {
                    if (!canAddAnotherTechnician) return;
                    setAssignment((prev) => ({
                        ...prev,
                        additional_technician_ids: [...(prev.additional_technician_ids || []), ""],
                    }));
                };

                const handleAddExtraTeam = () => {
                    if (!canAddAnotherTeam) return;
                    setAssignment((prev) => ({
                        ...prev,
                        additional_team_ids: [...(prev.additional_team_ids || []), ""],
                    }));
                };

                const handleAdditionalTechChange = (rowIdx, nextVal) => {
                    setAssignment((prev) => {
                        const nextTechs = [...(prev.additional_technician_ids || [])];
                        nextTechs[rowIdx] = nextVal;
                        const filledTechs = nextTechs.filter(Boolean);
                        const willBeOdd = filledTechs.length % 2 === 1;

                        if (willBeOdd) {
                            const flattenedFromTeams = [];
                            (prev.additional_team_ids || []).forEach((tid) => {
                                const tm = teams.find((t) => String(t.team_id) === String(tid));
                                if (tm && Array.isArray(tm.members)) {
                                    tm.members.forEach((m) => {
                                        const sid = String(m.user_id);
                                        if (
                                            sid !== String(prev.lead_technician_id) &&
                                            sid !== String(prev.assistant_technician_id) &&
                                            !nextTechs.includes(sid) &&
                                            !flattenedFromTeams.includes(sid)
                                        ) {
                                            flattenedFromTeams.push(sid);
                                        }
                                    });
                                }
                            });
                            return {
                                ...prev,
                                assign_mode: "individual",
                                assigned_team_id: "",
                                additional_team_ids: [],
                                additional_technician_ids: [...flattenedFromTeams, ...nextTechs],
                            };
                        }

                        return {
                            ...prev,
                            additional_technician_ids: nextTechs,
                        };
                    });
                };

                const handleRemoveAdditionalTech = (rowIdx) => {
                    setAssignment((prev) => {
                        const nextTechs = (prev.additional_technician_ids || []).filter((_, i) => i !== rowIdx);
                        const filledTechs = nextTechs.filter(Boolean);
                        const willBeOdd = filledTechs.length % 2 === 1;
                        return {
                            ...prev,
                            assign_mode: willBeOdd ? "individual" : prev.assign_mode,
                            assigned_team_id: willBeOdd ? "" : prev.assigned_team_id,
                            additional_team_ids: willBeOdd ? [] : prev.additional_team_ids,
                            additional_technician_ids: nextTechs,
                        };
                    });
                };

                const handleAdditionalTeamChange = (rowIdx, nextVal) => {
                    setAssignment((prev) => {
                        const nextTeams = [...(prev.additional_team_ids || [])];
                        nextTeams[rowIdx] = nextVal;
                        return {
                            ...prev,
                            additional_team_ids: nextTeams,
                        };
                    });
                };

                const handleRemoveAdditionalTeam = (rowIdx) => {
                    setAssignment((prev) => ({
                        ...prev,
                        additional_team_ids: (prev.additional_team_ids || []).filter((_, i) => i !== rowIdx),
                    }));
                };

                const getTechNameById = (uid) => {
                    const found = technicians.find((t) => Number(t.user_id) === Number(uid));
                    return found ? found.full_name : `Tech #${uid}`;
                };

                const isTeamMemberAlreadyPickedInOtherSlot = (team, excludeTeamRowIdx = -1, excludePrimaryTeam = false) => {
                    if (!team || !Array.isArray(team.members)) return false;
                    const memberIds = team.members.map((m) => Number(m.user_id)).filter(Boolean);
                    const pickedElsewhere = new Set();
                    if (!excludePrimaryTeam) {
                        if (assignment.lead_technician_id) pickedElsewhere.add(Number(assignment.lead_technician_id));
                        if (assignment.assistant_technician_id) pickedElsewhere.add(Number(assignment.assistant_technician_id));
                    }
                    rawAdditionalTeamRows.forEach((tid, idx) => {
                        if (idx === excludeTeamRowIdx || !tid) return;
                        const otherTm = teams.find((t) => String(t.team_id) === String(tid));
                        if (otherTm && Array.isArray(otherTm.members)) {
                            otherTm.members.forEach((m) => m?.user_id && pickedElsewhere.add(Number(m.user_id)));
                        }
                    });
                    selectedAdditionalTechIds.forEach((id) => pickedElsewhere.add(id));
                    return memberIds.some((mid) => pickedElsewhere.has(mid));
                };

                const extractTeamPair = (team) => {
                    if (!team || !Array.isArray(team.members)) {
                        return { leadId: "", asstId: "" };
                    }
                    const leadId = team.leader_id
                        ? String(team.leader_id)
                        : (team.members[0] ? String(team.members[0].user_id) : "");
                    const second = team.members.find((m) => String(m.user_id) !== leadId);
                    const asstId = second ? String(second.user_id) : "";
                    return { leadId, asstId };
                };

                const techToTeamName = new Map();
                teams.forEach((tm) => {
                    if (Array.isArray(tm.members)) {
                        tm.members.forEach((m) => {
                            if (m?.user_id && !techToTeamName.has(Number(m.user_id))) {
                                techToTeamName.set(Number(m.user_id), tm.team_name);
                            }
                        });
                    }
                });

                const handleToggleTeamCard = (tm) => {
                    const tidStr = String(tm.team_id);
                    setAssignment((prev) => {
                        const prevPrimary = String(prev.assigned_team_id || "");
                        const prevExtras = (prev.additional_team_ids || []).map(String).filter(Boolean);

                        // Unselect primary team -> promote first extra team if present
                        if (prevPrimary === tidStr) {
                            if (prevExtras.length > 0) {
                                const [promotedId, ...restExtras] = prevExtras;
                                const promotedTeam = teams.find((t) => String(t.team_id) === promotedId);
                                const pair = extractTeamPair(promotedTeam);
                                return {
                                    ...prev,
                                    assigned_team_id: promotedId,
                                    lead_technician_id: pair.leadId,
                                    assistant_technician_id: pair.asstId,
                                    additional_team_ids: restExtras,
                                };
                            }
                            return {
                                ...prev,
                                assigned_team_id: "",
                                lead_technician_id: "",
                                assistant_technician_id: "",
                                additional_team_ids: [],
                            };
                        }

                        // Unselect extra team
                        if (prevExtras.includes(tidStr)) {
                            return {
                                ...prev,
                                additional_team_ids: prevExtras.filter((id) => id !== tidStr),
                            };
                        }

                        // Select as primary team if none selected yet
                        if (!prevPrimary) {
                            const pair = extractTeamPair(tm);
                            return {
                                ...prev,
                                assign_mode: "team",
                                assigned_team_id: tidStr,
                                lead_technician_id: pair.leadId,
                                assistant_technician_id: pair.asstId,
                            };
                        }

                        // Otherwise add as additional team if slot permits
                        if (!canAddAnotherTeam) return prev;
                        return {
                            ...prev,
                            assign_mode: "team",
                            additional_team_ids: [...prevExtras, tidStr],
                        };
                    });
                };

                const handleToggleTechnicianCard = (tech) => {
                    const uidStr = String(tech.user_id);
                    setAssignment((prev) => {
                        const lead = String(prev.lead_technician_id || "");
                        const asst = String(prev.assistant_technician_id || "");
                        const extras = (prev.additional_technician_ids || []).map(String).filter(Boolean);

                        // Remove if currently Lead
                        if (lead === uidStr) {
                            const nextLead = asst || extras[0] || "";
                            const nextAsst = asst ? (extras[0] || "") : (extras[1] || "");
                            const nextExtras = asst ? extras.slice(1) : extras.slice(2);
                            return {
                                ...prev,
                                assign_mode: "individual",
                                assigned_team_id: "",
                                lead_technician_id: nextLead,
                                assistant_technician_id: nextAsst,
                                additional_technician_ids: nextExtras,
                            };
                        }

                        // Remove if currently Assistant
                        if (asst === uidStr) {
                            const [promoted, ...restExtras] = extras;
                            return {
                                ...prev,
                                assign_mode: "individual",
                                assigned_team_id: "",
                                assistant_technician_id: promoted || "",
                                additional_technician_ids: restExtras,
                            };
                        }

                        // Remove if currently Extra
                        if (extras.includes(uidStr)) {
                            const nextExtras = extras.filter((id) => id !== uidStr);
                            const willBeOdd = nextExtras.length % 2 === 1;
                            return {
                                ...prev,
                                assign_mode: willBeOdd ? "individual" : prev.assign_mode,
                                assigned_team_id: willBeOdd ? "" : prev.assigned_team_id,
                                additional_team_ids: willBeOdd ? [] : prev.additional_team_ids,
                                additional_technician_ids: nextExtras,
                            };
                        }

                        // Add to first open primary role (Lead -> Assistant)
                        if (!lead) {
                            return {
                                ...prev,
                                assign_mode: "individual",
                                assigned_team_id: "",
                                lead_technician_id: uidStr,
                            };
                        }
                        if (!asst) {
                            return {
                                ...prev,
                                assign_mode: "individual",
                                assigned_team_id: "",
                                assistant_technician_id: uidStr,
                            };
                        }

                        // Add as Extra technician (enforcing odd-tech disband rule)
                        if (!canAddAnotherTechnician) return prev;
                        const nextExtras = [...extras, uidStr];
                        const willBeOdd = nextExtras.length % 2 === 1;
                        if (willBeOdd) {
                            const flattenedFromTeams = [];
                            (prev.additional_team_ids || []).forEach((tid) => {
                                const tm = teams.find((t) => String(t.team_id) === String(tid));
                                if (tm && Array.isArray(tm.members)) {
                                    tm.members.forEach((m) => {
                                        const sid = String(m.user_id);
                                        if (
                                            sid !== lead &&
                                            sid !== asst &&
                                            !nextExtras.includes(sid) &&
                                            !flattenedFromTeams.includes(sid)
                                        ) {
                                            flattenedFromTeams.push(sid);
                                        }
                                    });
                                }
                            });
                            return {
                                ...prev,
                                assign_mode: "individual",
                                assigned_team_id: "",
                                additional_team_ids: [],
                                additional_technician_ids: [...flattenedFromTeams, ...nextExtras],
                            };
                        }

                        return {
                            ...prev,
                            additional_technician_ids: nextExtras,
                        };
                    });
                };

                const handleSwitchToCustomGroup = () => {
                    setAssignment((prev) => {
                        const lead = String(prev.lead_technician_id || "");
                        const asst = String(prev.assistant_technician_id || "");
                        const extras = (prev.additional_technician_ids || []).map(String).filter(Boolean);
                        const flattened = [...extras];
                        (prev.additional_team_ids || []).forEach((tid) => {
                            const tm = teams.find((t) => String(t.team_id) === String(tid));
                            if (tm && Array.isArray(tm.members)) {
                                tm.members.forEach((m) => {
                                    const sid = String(m.user_id);
                                    if (sid !== lead && sid !== asst && !flattened.includes(sid)) {
                                        flattened.push(sid);
                                    }
                                });
                            }
                        });
                        return {
                            ...prev,
                            assign_mode: "individual",
                            assigned_team_id: "",
                            additional_team_ids: [],
                            additional_technician_ids: flattened,
                        };
                    });
                };

                const handleSwitchToTeamsMode = () => {
                    if (isTeamsDisbandedForDate) return;
                    setAssignment((prev) => {
                        if (prev.assigned_team_id) {
                            return { ...prev, assign_mode: "team" };
                        }
                        // Try matching currently selected Lead + Assistant to an existing team
                        const matchedTeam = teams.find((tm) => {
                            const memberIds = Array.isArray(tm.members)
                                ? tm.members.map((m) => String(m.user_id))
                                : [];
                            return (
                                prev.lead_technician_id &&
                                prev.assistant_technician_id &&
                                memberIds.includes(String(prev.lead_technician_id)) &&
                                memberIds.includes(String(prev.assistant_technician_id))
                            );
                        });
                        if (matchedTeam) {
                            return {
                                ...prev,
                                assign_mode: "team",
                                assigned_team_id: String(matchedTeam.team_id),
                            };
                        }
                        return {
                            ...prev,
                            assign_mode: "team",
                            assigned_team_id: "",
                            lead_technician_id: "",
                            assistant_technician_id: "",
                            additional_team_ids: [],
                            additional_technician_ids: [],
                        };
                    });
                };

                const handleClearRoster = () => {
                    setAssignment((prev) => ({
                        ...prev,
                        assigned_team_id: "",
                        lead_technician_id: "",
                        assistant_technician_id: "",
                        additional_team_ids: [],
                        additional_technician_ids: [],
                    }));
                };

                const filteredTechPickerList = technicians.filter((tech) => {
                    const q = techSearchQuery.trim().toLowerCase();
                    if (!q) return true;
                    const tName = (techToTeamName.get(Number(tech.user_id)) || "").toLowerCase();
                    return (
                        String(tech.full_name || "").toLowerCase().includes(q) ||
                        tName.includes(q)
                    );
                });

                const availableSupportTechs = technicians.filter((tech) => {
                    const uid = Number(tech.user_id);
                    if (currentSelectedTechIds.includes(uid)) return false;
                    if (getTechUnavailableStatusOnDate(tech, modalDateYmd)) return false;
                    return getTechDailyCount(uid) < MAX_JOBS_PER_TEAM_PER_DAY;
                });

                return (
                    <Modal
                        open={!!approveModal}
                        title={`Manage Booking #${approveModal?.booking_id ?? ""}`}
                        message="Review booking and choose an action below."
                        confirmLabel={
                            assigning
                                ? "Processing..."
                                : isApproveSelected
                                ? "Approve & Assign"
                                : assignment.booking_status === "Payment Incomplete"
                                ? "Mark Payment Incomplete"
                                : "Send Reschedule Notice"
                        }
                        confirmDisabled={assigning || !canConfirmManage}
                        maxWidth={660}
                        onConfirm={handleAssign}
                        onCancel={() => !assigning && setApproveModal(null)}
                    >
                        <div style={{ display: "flex", flexDirection: "column", gap: 14 }}>
                            {/* Customer & Service Summary Box */}
                            {approveModal && (
                                <div
                                    style={{
                                        background: "#F8FAFC",
                                        border: "1px solid #E2E8F0",
                                        borderRadius: 12,
                                        padding: 12,
                                        display: "grid",
                                        gridTemplateColumns: "1fr 1fr",
                                        gap: 12,
                                        fontSize: 12,
                                    }}
                                >
                                    <div>
                                        <span style={{ color: "#64748B", fontWeight: 700, fontSize: 11 }}>Customer</span>
                                        <div style={{ fontWeight: 800, color: "#1E2F5F", marginTop: 2, fontSize: 13 }}>{approveModal.client_name}</div>
                                        <div style={{ color: "#475569", marginTop: 4, display: "flex", alignItems: "center", gap: 6 }}>
                                            <PhoneIcon size={13} color="#64748B" />
                                            <span>{approveModal.client_contact_number || "No contact"}</span>
                                        </div>
                                        <div style={{ color: "#475569", marginTop: 4, display: "flex", alignItems: "center", gap: 6 }}>
                                            <MapPinIcon size={13} color="#64748B" />
                                            <span>{approveModal.client_address || "No address"}</span>
                                        </div>
                                    </div>
                                    <div>
                                        <span style={{ color: "#64748B", fontWeight: 700, fontSize: 11 }}>Service</span>
                                        <div style={{ fontWeight: 800, color: "#2563EB", marginTop: 2, fontSize: 13 }}>{approveModal.service}</div>
                                        {Array.isArray(approveModal.units_data) && approveModal.units_data.length > 0 && (
                                            <div style={{ color: "#334155", marginTop: 4, fontSize: 11, fontWeight: 600 }}>
                                                {approveModal.units_data.map((u, idx) => (
                                                    <span key={idx}>
                                                        {idx > 0 ? " | " : ""}
                                                        {u.unit_type || "AC Unit"}{u.motor_type ? ` · ${u.motor_type}` : ""}{u.capacity ? ` · ${u.capacity}` : ""}
                                                    </span>
                                                ))}
                                            </div>
                                        )}
                                        <div style={{ color: "#475569", marginTop: 4, display: "flex", alignItems: "center", gap: 6 }}>
                                            <CalendarIcon size={13} color="#64748B" />
                                            <span>{formatDateTime(approveModal.scheduled_date)}</span>
                                        </div>
                                        <div style={{ color: "#475569", marginTop: 4, display: "flex", alignItems: "center", gap: 6 }}>
                                            <CreditCardIcon size={13} color="#64748B" />
                                            <span>{approveModal.payment_status} ({formatCurrency(approveModal.amount_paid)}) {approveModal.reference_number ? `• Ref: ${approveModal.reference_number}` : ""}</span>
                                        </div>
                                    </div>

                                    {/* Customer Uploaded Receipt / Payment Proof */}
                                    {(paymentProofs.length > 0 || !isOcularModal) && (
                                        <div
                                            style={{
                                                gridColumn: "1 / -1",
                                                borderTop: "1px solid #E2E8F0",
                                                paddingTop: 10,
                                                display: "flex",
                                                alignItems: "center",
                                                justifyContent: "space-between",
                                                gap: 10,
                                            }}
                                        >
                                            {paymentProofs.length > 0 ? (
                                                <>
                                                    <div style={{ display: "flex", alignItems: "center", gap: 10, minWidth: 0 }}>
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setReceiptLightbox({
                                                                    proofs: paymentProofs,
                                                                    activeIndex: 0,
                                                                    bookingId: approveModal.booking_id,
                                                                    clientName: approveModal.client_name,
                                                                })
                                                            }
                                                            style={{
                                                                padding: 0,
                                                                border: "1px solid #CBD5E1",
                                                                borderRadius: 8,
                                                                overflow: "hidden",
                                                                width: 38,
                                                                height: 38,
                                                                background: "#FFFFFF",
                                                                cursor: "pointer",
                                                                flexShrink: 0,
                                                            }}
                                                            title="View uploaded receipt"
                                                        >
                                                            <img
                                                                src={paymentProofs[0].receipt_url}
                                                                alt="Payment proof"
                                                                style={{ width: "100%", height: "100%", objectFit: "cover", display: "block" }}
                                                            />
                                                        </button>
                                                        <div style={{ minWidth: 0 }}>
                                                            <div style={{ fontSize: 11.5, fontWeight: 700, color: "#1E2F5F" }}>
                                                                Customer Receipt{paymentProofs.length > 1 ? ` (${paymentProofs.length})` : ""}
                                                            </div>
                                                            <div style={{ fontSize: 11, color: "#64748B", overflow: "hidden", textOverflow: "ellipsis", whiteSpace: "nowrap" }}>
                                                                {paymentProofs[0].sender_name || paymentProofs[0].sender_number
                                                                    ? [paymentProofs[0].sender_name, paymentProofs[0].sender_number].filter(Boolean).join(" · ")
                                                                    : paymentProofs[0].reference_number
                                                                    ? `Ref: ${paymentProofs[0].reference_number}`
                                                                    : "Uploaded proof attached"}
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setReceiptLightbox({
                                                                proofs: paymentProofs,
                                                                activeIndex: 0,
                                                                bookingId: approveModal.booking_id,
                                                                clientName: approveModal.client_name,
                                                            })
                                                        }
                                                        style={{
                                                            display: "inline-flex",
                                                            alignItems: "center",
                                                            gap: 6,
                                                            padding: "6px 11px",
                                                            borderRadius: 8,
                                                            border: "1px solid #BFDBFE",
                                                            background: "#EFF6FF",
                                                            color: "#1D4ED8",
                                                            fontSize: 11,
                                                            fontWeight: 700,
                                                            cursor: "pointer",
                                                            flexShrink: 0,
                                                        }}
                                                    >
                                                        <ImageIcon size={13} color="#1D4ED8" />
                                                        <span>View Receipt</span>
                                                    </button>
                                                </>
                                            ) : (
                                                <>
                                                    <span style={{ fontSize: 11, fontWeight: 700, color: "#64748B" }}>
                                                        Customer Receipt
                                                    </span>
                                                    <span style={{ fontSize: 11, color: "#94A3B8" }}>
                                                        No receipt uploaded
                                                    </span>
                                                </>
                                            )}
                                        </div>
                                    )}
                                </div>
                            )}

                            {/* Step 1: Booking Status */}
                            <div>
                                <label className="section-label" style={{ marginBottom: 6, display: "block", fontWeight: 700, color: "#1E2F5F", fontSize: 11 }}>
                                    Booking Status
                                </label>
                                <div style={{ display: "grid", gridTemplateColumns: isOcularModal ? "1fr 1fr" : "1fr 1fr 1fr", gap: 10 }}>
                                    {[
                                        {
                                            value: "Approved",
                                            title: "Approve",
                                            subtitle: isOcularModal ? "Assign 1–4 personnel" : "Assign technicians to job",
                                            activeBg: "#EFF6FF",
                                            activeBorder: "#2563EB",
                                            activeText: "#1E40AF",
                                        },
                                        ...(!isOcularModal
                                            ? [
                                                  {
                                                      value: "Payment Incomplete",
                                                      title: "Incomplete Payment",
                                                      subtitle: "10-min window to settle",
                                                      activeBg: "#FFFBEB",
                                                      activeBorder: "#D97706",
                                                      activeText: "#92400E",
                                                  },
                                              ]
                                            : []),
                                        {
                                            value: "Reschedule Notice",
                                            title: "Reschedule Notice",
                                            subtitle: "Request date change (Free)",
                                            activeBg: "#EAF2FF",
                                            activeBorder: "#2563EB",
                                            activeText: "#10213F",
                                        },
                                    ].map((opt) => {
                                        const isSel = assignment.booking_status === opt.value;
                                        return (
                                            <button
                                                key={opt.value}
                                                type="button"
                                                onClick={() =>
                                                    setAssignment((prev) => ({
                                                        ...prev,
                                                        booking_status: opt.value,
                                                    }))
                                                }
                                                style={{
                                                    textAlign: "left",
                                                    padding: "10px 12px",
                                                    borderRadius: 10,
                                                    border: `2px solid ${isSel ? opt.activeBorder : "#E2E8F0"}`,
                                                    background: isSel ? opt.activeBg : "#FFFFFF",
                                                    cursor: "pointer",
                                                    transition: "all 0.15s ease",
                                                }}
                                            >
                                                <div style={{ fontSize: 12, fontWeight: 800, color: isSel ? opt.activeText : "#1E2F5F" }}>
                                                    {opt.title}
                                                </div>
                                                <div style={{ fontSize: 11, color: "#64748B", marginTop: 2, lineHeight: 1.3 }}>
                                                    {opt.subtitle}
                                                </div>
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            {/* IF STATUS == APPROVED: Ocular Inspection Personnel OR Standard Technician Assignment */}
                            {isApproveSelected && isOcularModal && (
                                <div style={{ display: "flex", flexDirection: "column", gap: 10 }}>
                                    <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between", background: "#F1F5F9", padding: "8px 12px", borderRadius: 10 }}>
                                        <span style={{ fontSize: 11, fontWeight: 700, color: "#334155" }}>
                                            Assign Personnel (Technician / Admin Assistant) — Min 1, Max 4
                                        </span>
                                        <span style={{ fontSize: 11, fontWeight: 700, color: ocularCountValid ? "#16A34A" : "#D97706" }}>
                                            {selectedOcularIds.length} / 4 Selected
                                        </span>
                                    </div>

                                    {(isModalDateSunday || isDateSlotsFull) && (
                                        <div style={{ fontSize: 11, fontWeight: 700, color: "#DC2626" }}>
                                            {isModalDateSunday
                                                ? "⚠ Sunday is a rest day. Please send a Reschedule Notice."
                                                : `⚠ All ${MAX_DAILY_SLOTS} slots on ${modalDateYmd} are already assigned.`}
                                        </div>
                                    )}

                                    <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 8, maxHeight: 220, overflowY: "auto", padding: 2 }}>
                                        {[
                                            ...adminAssistants.map((a) => ({
                                                user_id: Number(a.user_id),
                                                full_name: a.full_name || a.name,
                                                role_label: "Admin Assistant",
                                                is_admin_asst: true,
                                            })),
                                            ...technicians.map((t) => ({
                                                user_id: Number(t.user_id),
                                                full_name: t.full_name || t.name,
                                                role_label: "Technician",
                                                is_admin_asst: false,
                                                unavailStatus: getTechUnavailableStatusOnDate(t, modalDateYmd),
                                            })),
                                        ].map((person) => {
                                            const isChecked = selectedOcularIds.includes(person.user_id);
                                            const isMaxReached = !isChecked && selectedOcularIds.length >= 4;
                                            const isUnavail = !isChecked && Boolean(person.unavailStatus);
                                            const isDisabled = isMaxReached || isUnavail;
                                            const checkboxId = `ocular-person-${person.user_id}`;
                                            return (
                                                <label
                                                    key={person.user_id}
                                                    htmlFor={checkboxId}
                                                    style={{
                                                        display: "flex",
                                                        alignItems: "center",
                                                        justifyContent: "space-between",
                                                        gap: 8,
                                                        padding: "8px 10px",
                                                        borderRadius: 9,
                                                        border: `1.5px solid ${isChecked ? "#2563EB" : "#E2E8F0"}`,
                                                        background: isChecked ? "#EFF6FF" : isDisabled ? "#F8FAFC" : "#FFFFFF",
                                                        cursor: isDisabled ? "not-allowed" : "pointer",
                                                        opacity: isDisabled ? 0.55 : 1,
                                                    }}
                                                >
                                                    <div style={{ display: "flex", alignItems: "center", gap: 8, minWidth: 0 }}>
                                                        <input
                                                            id={checkboxId}
                                                            type="checkbox"
                                                            checked={isChecked}
                                                            disabled={isDisabled}
                                                            onChange={() => {
                                                                setAssignment((prev) => {
                                                                    const cur = Array.isArray(prev.ocular_personnel_ids) ? prev.ocular_personnel_ids : [];
                                                                    if (cur.includes(person.user_id)) {
                                                                        return { ...prev, ocular_personnel_ids: cur.filter((id) => id !== person.user_id) };
                                                                    }
                                                                    if (cur.length >= 4) return prev;
                                                                    return { ...prev, ocular_personnel_ids: [...cur, person.user_id] };
                                                                });
                                                            }}
                                                            style={{ accentColor: "#2563EB", width: 15, height: 15, cursor: isDisabled ? "not-allowed" : "pointer" }}
                                                        />
                                                        <span style={{ fontSize: 12, fontWeight: 700, color: "#0F172A", overflow: "hidden", textOverflow: "ellipsis", whiteSpace: "nowrap" }}>
                                                            {person.full_name}
                                                        </span>
                                                    </div>
                                                    {person.unavailStatus ? (
                                                        <span style={{
                                                            fontSize: 10,
                                                            fontWeight: 700,
                                                            padding: "2px 6px",
                                                            borderRadius: 5,
                                                            background: "#FEF3C7",
                                                            color: "#92400E",
                                                            flexShrink: 0,
                                                        }}>
                                                            {person.unavailStatus.status}
                                                        </span>
                                                    ) : (
                                                        <span style={{
                                                            fontSize: 10,
                                                            fontWeight: 700,
                                                            padding: "2px 6px",
                                                            borderRadius: 5,
                                                            background: person.is_admin_asst ? "#F4F7FB" : "#EAF2FF",
                                                            color: person.is_admin_asst ? "#10213F" : "#2563EB",
                                                            flexShrink: 0,
                                                        }}>
                                                            {person.is_admin_asst ? "Admin Asst" : "Tech"}
                                                        </span>
                                                    )}
                                                </label>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}

                            {/* IF STATUS == APPROVED: Organized Team / Technician Group Selector */}
                            {isApproveSelected && !isOcularModal && (
                                <div style={{ display: "flex", flexDirection: "column", gap: 10 }}>
                                    {/* Top Bar: Mode Switcher + Daily Slot Meter */}
                                    <div
                                        style={{
                                            display: "flex",
                                            alignItems: "center",
                                            justifyContent: "space-between",
                                            gap: 8,
                                            flexWrap: "wrap",
                                            background: "#F8FAFC",
                                            border: "1px solid #E2E8F0",
                                            padding: "8px 10px",
                                            borderRadius: 10,
                                        }}
                                    >
                                        <div
                                            style={{
                                                display: "inline-flex",
                                                background: "#E2E8F0",
                                                padding: 3,
                                                borderRadius: 8,
                                                gap: 2,
                                            }}
                                        >
                                            <button
                                                type="button"
                                                disabled={isTeamsDisbandedForDate || teams.length === 0}
                                                title={
                                                    isTeamsDisbandedForDate
                                                        ? `Teams disbanded on ${modalDateYmd}`
                                                        : "Assign one or more formed teams"
                                                }
                                                onClick={handleSwitchToTeamsMode}
                                                style={{
                                                    padding: "5px 11px",
                                                    borderRadius: 6,
                                                    fontSize: 11.5,
                                                    fontWeight: 700,
                                                    border: "none",
                                                    cursor: isTeamsDisbandedForDate || teams.length === 0 ? "not-allowed" : "pointer",
                                                    opacity: isTeamsDisbandedForDate || teams.length === 0 ? 0.5 : 1,
                                                    background: effectiveAssignMode === "team" ? "#2563EB" : "transparent",
                                                    color: effectiveAssignMode === "team" ? "#FFFFFF" : "#475569",
                                                    transition: "all 0.12s ease",
                                                }}
                                            >
                                                {isTeamsDisbandedForDate ? "Teams (Disbanded)" : `Teams (${teams.length})`}
                                            </button>
                                            <button
                                                type="button"
                                                onClick={handleSwitchToCustomGroup}
                                                style={{
                                                    padding: "5px 11px",
                                                    borderRadius: 6,
                                                    fontSize: 11.5,
                                                    fontWeight: 700,
                                                    border: "none",
                                                    cursor: "pointer",
                                                    background: effectiveAssignMode === "individual" ? "#2563EB" : "transparent",
                                                    color: effectiveAssignMode === "individual" ? "#FFFFFF" : "#475569",
                                                    transition: "all 0.12s ease",
                                                }}
                                            >
                                                Custom Group
                                            </button>
                                        </div>

                                        <div style={{ display: "flex", alignItems: "center", gap: 6, flexWrap: "wrap" }}>
                                            <span
                                                style={{
                                                    fontSize: 11,
                                                    fontWeight: 700,
                                                    color: isDateSlotsFull || isModalDateSunday ? "#DC2626" : "#475569",
                                                    background: isDateSlotsFull || isModalDateSunday ? "#FEF2F2" : "#FFFFFF",
                                                    border: `1px solid ${isDateSlotsFull || isModalDateSunday ? "#FECACA" : "#E2E8F0"}`,
                                                    padding: "3px 8px",
                                                    borderRadius: 999,
                                                }}
                                            >
                                                {otherSlotsUsed}/{MAX_DAILY_SLOTS} booked
                                            </span>
                                            {currentBookingSlots > 1 && (
                                                <span
                                                    style={{
                                                        fontSize: 11,
                                                        fontWeight: 700,
                                                        background: "#DBEAFE",
                                                        color: "#1D4ED8",
                                                        padding: "3px 8px",
                                                        borderRadius: 999,
                                                    }}
                                                >
                                                    +{currentBookingSlots} slots
                                                </span>
                                            )}
                                        </div>
                                    </div>

                                    {isTeamsDisbandedForDate && (
                                        <div style={{ background: "#FFFBEB", border: "1px solid #FDE68A", borderRadius: 9, padding: "7px 10px", fontSize: 11, color: "#92400E", fontWeight: 600 }}>
                                            Teams disbanded on {modalDateYmd} — pick technicians individually below.
                                        </div>
                                    )}

                                    {/* MODE A: ONE-CLICK TEAM CARD GRID */}
                                    {effectiveAssignMode === "team" && (
                                        <div style={{ display: "flex", flexDirection: "column", gap: 8 }}>
                                            <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between", gap: 8 }}>
                                                <span style={{ fontSize: 11, fontWeight: 700, color: "#64748B", textTransform: "uppercase", letterSpacing: "0.04em" }}>
                                                    Select Team(s)
                                                </span>
                                                <span style={{ fontSize: 11, color: "#64748B" }}>
                                                    Click to add or remove
                                                </span>
                                            </div>

                                            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fill, minmax(235px, 1fr))", gap: 8, maxHeight: 230, overflowY: "auto", padding: 1 }}>
                                                {teams.map((tm) => {
                                                    const tidStr = String(tm.team_id);
                                                    const isPrimary = String(assignment.assigned_team_id) === tidStr;
                                                    const isExtra = selectedAdditionalTeamIds.includes(Number(tm.team_id));
                                                    const isSelected = isPrimary || isExtra;
                                                    const members = Array.isArray(tm.members) ? tm.members : [];
                                                    const unavailMemberStatus = members
                                                        .map((m) => getTechStatusOnModalDate(m?.user_id))
                                                        .find(Boolean);
                                                    const teamFull = getTeamDailyCount(tm) >= MAX_JOBS_PER_TEAM_PER_DAY;
                                                    const memberOverlap = !isSelected && isTeamMemberAlreadyPickedInOtherSlot(tm, -1, false);
                                                    const slotBlocked = !isSelected && Boolean(assignment.assigned_team_id) && !canAddAnotherTeam;
                                                    const disabled = !isSelected && (teamFull || Boolean(unavailMemberStatus) || memberOverlap || slotBlocked || isModalDateSunday);

                                                    const memberNames = members
                                                        .map((m) => m.full_name || m.name)
                                                        .filter(Boolean);

                                                    return (
                                                        <button
                                                            key={tm.team_id}
                                                            type="button"
                                                            disabled={disabled}
                                                            onClick={() => handleToggleTeamCard(tm)}
                                                            style={{
                                                                textAlign: "left",
                                                                padding: "9px 11px",
                                                                borderRadius: 10,
                                                                border: isPrimary
                                                                    ? "1.5px solid #2563EB"
                                                                    : isExtra
                                                                    ? "1.5px solid #6366F1"
                                                                    : "1px solid #E2E8F0",
                                                                background: isPrimary
                                                                    ? "#EFF6FF"
                                                                    : isExtra
                                                                    ? "#EEF2FF"
                                                                    : disabled
                                                                    ? "#F8FAFC"
                                                                    : "#FFFFFF",
                                                                opacity: disabled ? 0.55 : 1,
                                                                cursor: disabled ? "not-allowed" : "pointer",
                                                                display: "flex",
                                                                flexDirection: "column",
                                                                gap: 5,
                                                                transition: "all 0.12s ease",
                                                            }}
                                                        >
                                                            <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between", gap: 6 }}>
                                                                <span style={{ fontSize: 12.5, fontWeight: 800, color: isSelected ? "#10213F" : "#1E293B" }}>
                                                                    {tm.team_name}
                                                                </span>
                                                                {isPrimary ? (
                                                                    <span style={{ fontSize: 10, fontWeight: 700, background: "#2563EB", color: "#FFFFFF", padding: "1.5px 7px", borderRadius: 999 }}>
                                                                        ✓ Primary
                                                                    </span>
                                                                ) : isExtra ? (
                                                                    <span style={{ fontSize: 10, fontWeight: 700, background: "#4F46E5", color: "#FFFFFF", padding: "1.5px 7px", borderRadius: 999 }}>
                                                                        ✓ +1 Slot
                                                                    </span>
                                                                ) : unavailMemberStatus ? (
                                                                    <span style={{ fontSize: 10, fontWeight: 700, background: "#FEF3C7", color: "#92400E", padding: "1.5px 7px", borderRadius: 999 }}>
                                                                        {unavailMemberStatus.status}
                                                                    </span>
                                                                ) : teamFull ? (
                                                                    <span style={{ fontSize: 10, fontWeight: 700, background: "#FEE2E2", color: "#B91C1C", padding: "1.5px 7px", borderRadius: 999 }}>
                                                                        Booked
                                                                    </span>
                                                                ) : memberOverlap ? (
                                                                    <span style={{ fontSize: 10, fontWeight: 700, background: "#F1F5F9", color: "#64748B", padding: "1.5px 7px", borderRadius: 999 }}>
                                                                        In Roster
                                                                    </span>
                                                                ) : slotBlocked ? (
                                                                    <span style={{ fontSize: 10, fontWeight: 600, background: "#F1F5F9", color: "#64748B", padding: "1.5px 7px", borderRadius: 999 }}>
                                                                        Slot Full
                                                                    </span>
                                                                ) : (
                                                                    <span style={{ fontSize: 10, fontWeight: 700, color: "#059669", background: "#ECFDF5", border: "1px solid #A7F3D0", padding: "1px 7px", borderRadius: 999 }}>
                                                                        Available
                                                                    </span>
                                                                )}
                                                            </div>
                                                            <div style={{ fontSize: 11, color: "#475569", lineHeight: 1.35 }}>
                                                                {memberNames.length > 0
                                                                    ? memberNames.join(" · ")
                                                                    : tm.leader_name || "No members"}
                                                            </div>
                                                        </button>
                                                    );
                                                })}
                                            </div>

                                            {/* Optional Support Technician Quick-Add */}
                                            {assignment.assigned_team_id && availableSupportTechs.length > 0 && (
                                                <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
                                                    <button
                                                        type="button"
                                                        onClick={() => setShowSupportTechPicker((v) => !v)}
                                                        style={{
                                                            alignSelf: "flex-start",
                                                            border: "1px dashed #CBD5E1",
                                                            background: "#FFFFFF",
                                                            color: "#1E2F5F",
                                                            fontSize: 11,
                                                            fontWeight: 700,
                                                            padding: "4px 10px",
                                                            borderRadius: 8,
                                                            cursor: "pointer",
                                                        }}
                                                    >
                                                        {showSupportTechPicker ? "− Hide Individual Support" : "+ Add Support Technician"}
                                                    </button>

                                                    {showSupportTechPicker && (
                                                        <div
                                                            style={{
                                                                display: "flex",
                                                                flexWrap: "wrap",
                                                                gap: 6,
                                                                padding: 8,
                                                                borderRadius: 9,
                                                                background: "#F8FAFC",
                                                                border: "1px solid #E2E8F0",
                                                            }}
                                                        >
                                                            {availableSupportTechs.map((tech) => (
                                                                <button
                                                                    key={tech.user_id}
                                                                    type="button"
                                                                    disabled={!canAddAnotherTechnician}
                                                                    onClick={() => handleToggleTechnicianCard(tech)}
                                                                    style={{
                                                                        padding: "4px 9px",
                                                                        borderRadius: 999,
                                                                        border: "1px solid #CBD5E1",
                                                                        background: "#FFFFFF",
                                                                        color: canAddAnotherTechnician ? "#1E293B" : "#94A3B8",
                                                                        fontSize: 11,
                                                                        fontWeight: 600,
                                                                        cursor: canAddAnotherTechnician ? "pointer" : "not-allowed",
                                                                    }}
                                                                >
                                                                    + {tech.full_name}
                                                                </button>
                                                            ))}
                                                        </div>
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    )}

                                    {/* MODE B: ONE-CLICK CUSTOM GROUP TECHNICIAN PICKER */}
                                    {effectiveAssignMode === "individual" && (
                                        <div style={{ display: "flex", flexDirection: "column", gap: 8 }}>
                                            <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between", gap: 8, flexWrap: "wrap" }}>
                                                <span style={{ fontSize: 11, fontWeight: 700, color: "#64748B", textTransform: "uppercase", letterSpacing: "0.04em" }}>
                                                    Select Technicians (1st = Lead, 2nd = Assistant)
                                                </span>
                                                {technicians.length > 6 && (
                                                    <input
                                                        type="text"
                                                        value={techSearchQuery}
                                                        onChange={(e) => setTechSearchQuery(e.target.value)}
                                                        placeholder="Search technician..."
                                                        style={{
                                                            padding: "4px 9px",
                                                            fontSize: 11.5,
                                                            borderRadius: 7,
                                                            border: "1px solid #CBD5E1",
                                                            width: 170,
                                                            outline: "none",
                                                        }}
                                                    />
                                                )}
                                            </div>

                                            <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fill, minmax(210px, 1fr))", gap: 7, maxHeight: 220, overflowY: "auto", padding: 1 }}>
                                                {filteredTechPickerList.map((tech) => {
                                                    const uid = Number(tech.user_id);
                                                    const uidStr = String(uid);
                                                    const isLead = String(assignment.lead_technician_id) === uidStr;
                                                    const isAsst = String(assignment.assistant_technician_id) === uidStr;
                                                    const isExtra = selectedAdditionalTechIds.includes(uid);
                                                    const isSelected = isLead || isAsst || isExtra;
                                                    const isFull = getTechDailyCount(uid) >= MAX_JOBS_PER_TEAM_PER_DAY;
                                                    const techUnavail = getTechUnavailableStatusOnDate(tech, modalDateYmd);
                                                    const needsExtraSlot = !isSelected && Boolean(assignment.lead_technician_id && assignment.assistant_technician_id);
                                                    const slotBlocked = needsExtraSlot && !canAddAnotherTechnician;
                                                    const disabled = !isSelected && (isFull || Boolean(techUnavail) || slotBlocked || isModalDateSunday);
                                                    const teamLabel = techToTeamName.get(uid);

                                                    return (
                                                        <button
                                                            key={tech.user_id}
                                                            type="button"
                                                            disabled={disabled}
                                                            onClick={() => handleToggleTechnicianCard(tech)}
                                                            style={{
                                                                textAlign: "left",
                                                                padding: "8px 10px",
                                                                borderRadius: 9,
                                                                border: isLead
                                                                    ? "1.5px solid #2563EB"
                                                                    : isAsst
                                                                    ? "1.5px solid #0F172A"
                                                                    : isExtra
                                                                    ? "1.5px solid #6366F1"
                                                                    : "1px solid #E2E8F0",
                                                                background: isLead
                                                                    ? "#EFF6FF"
                                                                    : isAsst
                                                                    ? "#F1F5F9"
                                                                    : isExtra
                                                                    ? "#EEF2FF"
                                                                    : disabled
                                                                    ? "#F8FAFC"
                                                                    : "#FFFFFF",
                                                                opacity: disabled ? 0.55 : 1,
                                                                cursor: disabled ? "not-allowed" : "pointer",
                                                                display: "flex",
                                                                alignItems: "center",
                                                                justifyContent: "space-between",
                                                                gap: 8,
                                                                transition: "all 0.12s ease",
                                                            }}
                                                        >
                                                            <div style={{ minWidth: 0 }}>
                                                                <div style={{ fontSize: 12, fontWeight: 700, color: "#0F172A", whiteSpace: "nowrap", overflow: "hidden", textOverflow: "ellipsis" }}>
                                                                    {tech.full_name}
                                                                </div>
                                                                {teamLabel && (
                                                                    <div style={{ fontSize: 10, color: "#64748B", fontWeight: 600 }}>
                                                                        {teamLabel}
                                                                    </div>
                                                                )}
                                                            </div>
                                                            {isLead ? (
                                                                <span style={{ fontSize: 10, fontWeight: 700, background: "#2563EB", color: "#FFFFFF", padding: "1.5px 7px", borderRadius: 999, flexShrink: 0 }}>
                                                                    Lead
                                                                </span>
                                                            ) : isAsst ? (
                                                                <span style={{ fontSize: 10, fontWeight: 700, background: "#10213F", color: "#FFFFFF", padding: "1.5px 7px", borderRadius: 999, flexShrink: 0 }}>
                                                                    Assistant
                                                                </span>
                                                            ) : isExtra ? (
                                                                <span style={{ fontSize: 10, fontWeight: 700, background: "#4F46E5", color: "#FFFFFF", padding: "1.5px 7px", borderRadius: 999, flexShrink: 0 }}>
                                                                    Extra
                                                                </span>
                                                            ) : techUnavail ? (
                                                                <span style={{ fontSize: 10, fontWeight: 700, background: "#FEF3C7", color: "#92400E", padding: "1.5px 7px", borderRadius: 999, flexShrink: 0 }}>
                                                                    {techUnavail.status}
                                                                </span>
                                                            ) : isFull ? (
                                                                <span style={{ fontSize: 10, fontWeight: 700, background: "#FEE2E2", color: "#B91C1C", padding: "1.5px 7px", borderRadius: 999, flexShrink: 0 }}>
                                                                    Booked
                                                                </span>
                                                            ) : (
                                                                <span style={{ width: 8, height: 8, borderRadius: "50%", background: "#10B981", flexShrink: 0 }} title="Available" />
                                                            )}
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    )}

                                    {exceedsDailyLimit && (
                                        <div style={{ fontSize: 11, color: "#DC2626", fontWeight: 600 }}>
                                            {isModalDateSunday
                                                ? "Sunday is a rest day. Please send a Reschedule Notice."
                                                : anySelectedTechUnavailable
                                                ? `Unavailable on ${modalDateYmd}: ${selectedUnavailableTechs.map((x) => `${x.name} (${x.status})`).join(", ")}.`
                                                : isDateSlotsFull
                                                ? `Exceeds ${MAX_DAILY_SLOTS} daily slots on ${modalDateYmd} (${projectedSlotsOnDate}/${MAX_DAILY_SLOTS}).`
                                                : `A selected technician already has a job on ${modalDateYmd}.`}
                                        </div>
                                    )}

                                    {/* UNIFIED ASSIGNED ROSTER SUMMARY CARD */}
                                    <div
                                        style={{
                                            background: isBothSelected && !hasIncompleteAdditional ? "#F0FDF4" : "#F8FAFC",
                                            border: `1px solid ${isBothSelected && !hasIncompleteAdditional ? "#86EFAC" : "#E2E8F0"}`,
                                            borderRadius: 10,
                                            padding: "10px 12px",
                                            display: "flex",
                                            flexDirection: "column",
                                            gap: 7,
                                        }}
                                    >
                                        <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between", gap: 8, flexWrap: "wrap" }}>
                                            <span style={{ fontSize: 11, fontWeight: 800, color: isBothSelected ? "#166534" : "#64748B" }}>
                                                {currentSelectedTechIds.length > 0
                                                    ? `Assigned Roster · ${currentSelectedTechIds.length} tech${currentSelectedTechIds.length > 1 ? "s" : ""} (${currentBookingSlots} slot${currentBookingSlots > 1 ? "s" : ""})`
                                                    : "Assigned Roster"}
                                            </span>
                                            <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
                                                {isBothSelected && (
                                                    <button
                                                        type="button"
                                                        onClick={handleSwapRoles}
                                                        style={{
                                                            border: "1px solid #BFDBFE",
                                                            background: "#FFFFFF",
                                                            color: "#2563EB",
                                                            fontSize: 10.5,
                                                            fontWeight: 700,
                                                            padding: "2px 8px",
                                                            borderRadius: 6,
                                                            cursor: "pointer",
                                                        }}
                                                    >
                                                        ⇄ Swap Lead
                                                    </button>
                                                )}
                                                {currentSelectedTechIds.length > 0 && (
                                                    <button
                                                        type="button"
                                                        onClick={handleClearRoster}
                                                        style={{
                                                            border: "none",
                                                            background: "transparent",
                                                            color: "#64748B",
                                                            fontSize: 10.5,
                                                            fontWeight: 700,
                                                            cursor: "pointer",
                                                            padding: "2px 4px",
                                                        }}
                                                    >
                                                        Clear
                                                    </button>
                                                )}
                                                {isBothSelected && !hasIncompleteAdditional ? (
                                                    <span style={{ fontSize: 11, fontWeight: 700, color: "#16A34A" }}>
                                                        ✓ Ready
                                                    </span>
                                                ) : (
                                                    <span style={{ fontSize: 11, fontWeight: 600, color: "#D97706" }}>
                                                        Select at least 2
                                                    </span>
                                                )}
                                            </div>
                                        </div>

                                        {currentSelectedTechIds.length > 0 ? (
                                            <div style={{ display: "flex", flexWrap: "wrap", gap: 6, alignItems: "center" }}>
                                                {selectedLead && (
                                                    <span style={{ display: "inline-flex", alignItems: "center", gap: 5, fontSize: 11.5, fontWeight: 700, background: "#FFFFFF", border: "1px solid #BFDBFE", color: "#1E293B", padding: "3px 8px", borderRadius: 7 }}>
                                                        <span style={{ fontSize: 9.5, fontWeight: 800, background: "#2563EB", color: "#FFFFFF", padding: "1px 5px", borderRadius: 4 }}>LEAD</span>
                                                        {selectedLead.full_name}
                                                    </span>
                                                )}
                                                {selectedAssistant && (
                                                    <span style={{ display: "inline-flex", alignItems: "center", gap: 5, fontSize: 11.5, fontWeight: 700, background: "#FFFFFF", border: "1px solid #CBD5E1", color: "#1E293B", padding: "3px 8px", borderRadius: 7 }}>
                                                        <span style={{ fontSize: 9.5, fontWeight: 800, background: "#475569", color: "#FFFFFF", padding: "1px 5px", borderRadius: 4 }}>ASST</span>
                                                        {selectedAssistant.full_name}
                                                    </span>
                                                )}
                                                {!isTeamsDisbandedForDate &&
                                                    selectedAdditionalTeams.map((tm) => (
                                                        <span
                                                            key={`chip-team-${tm.team_id}`}
                                                            style={{ display: "inline-flex", alignItems: "center", gap: 5, fontSize: 11.5, fontWeight: 700, background: "#EEF2FF", border: "1px solid #C7D2FE", color: "#3730A3", padding: "3px 8px", borderRadius: 7 }}
                                                        >
                                                            + {tm.team_name}
                                                            <button
                                                                type="button"
                                                                onClick={() => handleToggleTeamCard(tm)}
                                                                aria-label={`Remove ${tm.team_name}`}
                                                                style={{ border: "none", background: "transparent", color: "#4338CA", cursor: "pointer", fontWeight: 800, padding: 0, lineHeight: 1 }}
                                                            >
                                                                ×
                                                            </button>
                                                        </span>
                                                    ))}
                                                {selectedAdditionalTechIds.map((uid) => (
                                                    <span
                                                        key={`chip-tech-${uid}`}
                                                        style={{ display: "inline-flex", alignItems: "center", gap: 5, fontSize: 11.5, fontWeight: 600, background: "#FFFFFF", border: "1px solid #CBD5E1", color: "#334155", padding: "3px 8px", borderRadius: 7 }}
                                                    >
                                                        + {getTechNameById(uid)}
                                                        <button
                                                            type="button"
                                                            onClick={() => handleToggleTechnicianCard({ user_id: uid })}
                                                            aria-label="Remove technician"
                                                            style={{ border: "none", background: "transparent", color: "#64748B", cursor: "pointer", fontWeight: 800, padding: 0, lineHeight: 1 }}
                                                        >
                                                            ×
                                                        </button>
                                                    </span>
                                                ))}
                                            </div>
                                        ) : (
                                            <div style={{ fontSize: 11.5, color: "#94A3B8" }}>
                                                {effectiveAssignMode === "team"
                                                    ? "Click a team above to assign."
                                                    : "Click at least 2 technicians above to assign."}
                                            </div>
                                        )}
                                    </div>
                                </div>
                            )}

                            {/* IF STATUS == PAYMENT INCOMPLETE */}
                            {assignment.booking_status === "Payment Incomplete" && (
                                <div style={{ background: "#FFFBEB", border: "1px solid #FCD34D", borderRadius: 10, padding: 12, fontSize: 12, color: "#92400E" }}>
                                    <div style={{ fontWeight: 700, marginBottom: 4 }}>
                                        Payment Incomplete (10-Minute Timer)
                                    </div>
                                    <p style={{ margin: "0 0 8px", lineHeight: 1.4, fontSize: 11 }}>
                                        Customer will be given 10 minutes to settle payment, after which the booking will be automatically cancelled.
                                    </p>
                                    <input
                                        type="text"
                                        className="input-field"
                                        placeholder="Optional note to customer..."
                                        value={assignment.manager_note}
                                        onChange={(e) => setAssignment(prev => ({ ...prev, manager_note: e.target.value }))}
                                        style={{ width: "100%", background: "#FFFFFF", fontSize: 12 }}
                                    />
                                </div>
                            )}

                            {/* IF STATUS == RESCHEDULE NOTICE */}
                            {assignment.booking_status === "Reschedule Notice" && (
                                <div style={{ background: "#EEF2FF", border: "1px solid #C7D2FE", borderRadius: 10, padding: 12, fontSize: 12, color: "#3730A3" }}>
                                    <div style={{ fontWeight: 700, marginBottom: 4 }}>
                                        Reschedule Notice (Free)
                                    </div>
                                    <p style={{ margin: "0 0 8px", lineHeight: 1.4, fontSize: 11 }}>
                                        Customer will be notified to pick another available date and time slot free of charge.
                                    </p>
                                    <input
                                        type="text"
                                        className="input-field"
                                        placeholder="Optional note explaining why..."
                                        value={assignment.manager_note}
                                        onChange={(e) => setAssignment(prev => ({ ...prev, manager_note: e.target.value }))}
                                        style={{ width: "100%", background: "#FFFFFF", fontSize: 12 }}
                                    />
                                </div>
                            )}
                        </div>
                    </Modal>
                );
            })()}

            {/* Review Turn Over Payment & Service Report Modal */}
            <Modal
                show={!!completeModal && !invalidModal}
                onClose={() => !completing && setCompleteModal(null)}
                maxWidth="xl"
                padding={0}
            >
                {completeModal && (() => {
                    const turnover = completeModal.payment_turnover || completeModal.service_details?.payment_turnover || {};
                    const diagnosis = turnover.diagnosis || completeModal.report_diagnosis || "—";
                    const workDone = turnover.work_done || completeModal.report_work_done || "—";
                    const acBrand = turnover.ac_brand || completeModal.report_ac_brand || "";
                    const acType = turnover.ac_type || completeModal.report_ac_type || "";
                    const partsReplaced = turnover.parts_replaced || completeModal.report_parts_replaced || "";
                    const proofImageUrl = turnover.proof_image_url || null;

                    return (
                        <div style={{ padding: 24 }}>
                            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", marginBottom: 16 }}>
                                <div>
                                    <h3 style={{ fontSize: 17, fontWeight: 800, color: "#0F172A", margin: 0 }}>
                                        Review Turn Over Payment
                                    </h3>
                                    <p style={{ fontSize: 12, color: "#64748B", margin: "4px 0 0" }}>
                                        Booking #{completeModal.booking_id} · {completeModal.service} for {completeModal.client_name}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => !completing && setCompleteModal(null)}
                                    style={{ background: "none", border: "none", fontSize: 18, color: "#94A3B8", cursor: "pointer" }}
                                >
                                    ✕
                                </button>
                            </div>

                            <div style={{ display: "flex", flexDirection: "column", gap: 14, maxHeight: "68vh", overflowY: "auto", paddingRight: 4 }}>
                                {/* Payment Breakdown */}
                                <div style={{ background: "#F0FDF4", border: "1px solid #BBF7D0", borderRadius: 12, padding: 14 }}>
                                    {completeModal.ac_unit_order && (
                                        <div style={{ marginBottom: 8, paddingBottom: 8, borderBottom: "1px dashed #86EFAC" }}>
                                            <div style={{ fontSize: 11, fontWeight: 800, color: "#1E40AF", marginBottom: 4 }}>
                                                AC Unit Purchase #{completeModal.ac_unit_order.order_id} · {completeModal.ac_unit_order.unit_brand} {completeModal.ac_unit_order.unit_model}
                                            </div>
                                            <div style={{ display: "flex", justifyContent: "space-between", fontSize: 12, color: "#475569", marginBottom: 3 }}>
                                                <span>Unit Price (Less Down Payment: {formatCurrency(completeModal.ac_unit_order.down_payment_amount || 0)})</span>
                                                <span style={{ fontWeight: 700, color: "#0F172A" }}>
                                                    {formatCurrency(turnover.unit_remaining_balance ?? completeModal.ac_unit_order.remaining_balance ?? 0)}
                                                </span>
                                            </div>
                                            <div style={{ display: "flex", justifyContent: "space-between", fontSize: 12, color: "#475569" }}>
                                                <span>Delivery Fee</span>
                                                <span style={{ fontWeight: 700, color: "#0F172A" }}>
                                                    {formatCurrency(turnover.delivery_fee ?? completeModal.ac_unit_order.delivery_fee ?? 0)}
                                                </span>
                                            </div>
                                        </div>
                                    )}
                                    {(completeModal.item_order || Number(turnover.spare_part_remaining_balance ?? completeModal.service_details?.spare_part_remaining_balance ?? 0) > 0) && (() => {
                                        const spRem = Number(
                                            turnover.spare_part_remaining_balance ??
                                            completeModal.item_order?.remaining_balance ??
                                            completeModal.service_details?.spare_part_remaining_balance ??
                                            0
                                        );
                                        const spPaid = Number(
                                            turnover.spare_part_paid_amount ??
                                            completeModal.item_order?.amount_paid ??
                                            completeModal.service_details?.spare_part_paid_amount ??
                                            0
                                        );
                                        const spName = turnover.spare_part_name || completeModal.item_order?.item_name || completeModal.service_details?.spare_part_name || "Spare Part";
                                        const spQty = turnover.spare_part_quantity || completeModal.item_order?.quantity || completeModal.service_details?.spare_part_quantity || 1;
                                        const spOrderId = turnover.item_order_id || completeModal.item_order?.order_id || completeModal.service_details?.item_order_id;
                                        return (
                                            <div style={{ marginBottom: 8, paddingBottom: 8, borderBottom: "1px dashed #86EFAC" }}>
                                                <div style={{ fontSize: 11, fontWeight: 800, color: "#1E40AF", marginBottom: 4 }}>
                                                    Delivered &amp; Replaced Part {spOrderId ? `#${spOrderId} · ` : ""}{spQty}x {spName}
                                                </div>
                                                <div style={{ display: "flex", justifyContent: "space-between", fontSize: 12, color: "#475569" }}>
                                                    <span>Spare Part Balance (Less Paid: {formatCurrency(spPaid)})</span>
                                                    <span style={{ fontWeight: 700, color: "#0F172A" }}>
                                                        {formatCurrency(spRem)}
                                                    </span>
                                                </div>
                                            </div>
                                        );
                                    })()}
                                    <div style={{ display: "flex", justifyContent: "space-between", fontSize: 12, color: "#475569", marginBottom: 4 }}>
                                        <span>
                                            {completeModal.ac_unit_order
                                                ? "Installation Service Fee"
                                                : (completeModal.item_order || Number(turnover.spare_part_remaining_balance || 0) > 0)
                                                ? "Repair / Service Fee"
                                                : "Total Service Fee"}
                                        </span>
                                        <span style={{ fontWeight: 700, color: "#0F172A" }}>
                                            {formatCurrency(
                                                (completeModal.item_order || Number(turnover.spare_part_remaining_balance || 0) > 0) && turnover.installation_fee !== undefined
                                                    ? turnover.installation_fee
                                                    : (turnover.total_service_price || 0)
                                            )}
                                        </span>
                                    </div>
                                    <div style={{ display: "flex", justifyContent: "space-between", fontSize: 12, color: "#2563EB", marginBottom: 6 }}>
                                        <span>Less Reservation Fee</span>
                                        <span style={{ fontWeight: 700 }}>
                                            {(completeModal.service_details?.booking_fee_waived || completeModal.item_order || Number(turnover.reservation_down_payment) === 0)
                                                ? `${formatCurrency(0)} (Waived)`
                                                : `- ${formatCurrency(turnover.reservation_down_payment || 50)}`}
                                        </span>
                                    </div>
                                    <div style={{ borderTop: "1px dashed #86EFAC", paddingTop: 8, display: "flex", justifyContent: "space-between", alignItems: "center", fontSize: 14, fontWeight: 800, color: "#15803D" }}>
                                        <span>Net Balance Turned Over</span>
                                        <span>
                                            {formatCurrency(turnover.net_collected || 0)} ({turnover.payment_method || completeModal.service_payment_method || "Cash"})
                                        </span>
                                    </div>
                                    {turnover.reference_number && (
                                        <div style={{ marginTop: 6, fontSize: 12, color: "#166534", fontWeight: 600 }}>
                                            Ref: {turnover.reference_number}
                                        </div>
                                    )}
                                </div>

                                {/* Service Details */}
                                <div style={{ background: "#F8FAFC", border: "1px solid #E2E8F0", borderRadius: 12, padding: 14, display: "flex", flexDirection: "column", gap: 10 }}>
                                    <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 10 }}>
                                        <div>
                                            <div style={{ fontSize: 11, fontWeight: 700, color: "#64748B" }}>Diagnosis &amp; Findings</div>
                                            <div style={{ fontSize: 13, color: "#0F172A", marginTop: 2 }}>{diagnosis}</div>
                                        </div>
                                        <div>
                                            <div style={{ fontSize: 11, fontWeight: 700, color: "#64748B" }}>Work Performed</div>
                                            <div style={{ fontSize: 13, color: "#0F172A", marginTop: 2 }}>{workDone}</div>
                                        </div>
                                    </div>

                                    {(acBrand || acType || partsReplaced) && (
                                        <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 10, borderTop: "1px solid #E2E8F0", paddingTop: 8 }}>
                                            <div>
                                                <div style={{ fontSize: 11, fontWeight: 700, color: "#64748B" }}>AC Unit</div>
                                                <div style={{ fontSize: 12, fontWeight: 600, color: "#0F172A", marginTop: 2 }}>
                                                    {[acBrand, acType].filter(Boolean).join(" · ") || "—"}
                                                </div>
                                            </div>
                                            <div>
                                                <div style={{ fontSize: 11, fontWeight: 700, color: "#64748B" }}>Parts Replaced</div>
                                                <div style={{ fontSize: 12, fontWeight: 600, color: "#0F172A", marginTop: 2 }}>
                                                    {partsReplaced || "None"}
                                                </div>
                                            </div>
                                        </div>
                                    )}

                                    <div style={{ borderTop: "1px solid #E2E8F0", paddingTop: 8, fontSize: 12, color: "#475569" }}>
                                        <strong style={{ color: "#0F172A" }}>Technicians:</strong>{" "}
                                        {completeModal.lead_technician_name
                                            ? `${completeModal.lead_technician_name} & ${completeModal.assistant_technician_name || "Assistant"}`
                                            : completeModal.assigned_tech_name || "Assigned Team"}
                                    </div>
                                </div>

                                {/* Proof Picture */}
                                {proofImageUrl && (
                                    <div>
                                        <div style={{ fontSize: 11, fontWeight: 700, color: "#475569", marginBottom: 6 }}>
                                            Technician Turnover Proof Picture
                                        </div>
                                        <div style={{ border: "1px solid #E2E8F0", borderRadius: 12, padding: 8, background: "#FFFFFF", textAlign: "center" }}>
                                            <a href={proofImageUrl} target="_blank" rel="noreferrer" title="Click to view full image">
                                                <img
                                                    src={proofImageUrl}
                                                    alt="Turnover Proof"
                                                    style={{ maxWidth: "100%", maxHeight: 220, borderRadius: 8, objectFit: "contain" }}
                                                />
                                            </a>
                                        </div>
                                    </div>
                                )}
                            </div>

                            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", gap: 10, marginTop: 20, paddingTop: 14, borderTop: "1px solid #F1F5F9" }}>
                                <button
                                    type="button"
                                    disabled={completing}
                                    onClick={() => setInvalidModal(true)}
                                    style={{
                                        padding: "9px 16px",
                                        borderRadius: 10,
                                        border: "1px solid #FECACA",
                                        background: "#FEF2F2",
                                        color: "#DC2626",
                                        fontSize: 12,
                                        fontWeight: 700,
                                        cursor: "pointer",
                                    }}
                                >
                                    Invalid
                                </button>
                                <div style={{ display: "flex", gap: 8 }}>
                                    <button
                                        type="button"
                                        className="btn-secondary"
                                        disabled={completing}
                                        onClick={() => setCompleteModal(null)}
                                    >
                                        Cancel
                                    </button>
                                    <button
                                        type="button"
                                        disabled={completing}
                                        onClick={handleCompleteBooking}
                                        style={{
                                            padding: "9px 18px",
                                            borderRadius: 10,
                                            border: "none",
                                            background: "#16A34A",
                                            color: "#FFFFFF",
                                            fontSize: 12,
                                            fontWeight: 700,
                                            cursor: completing ? "not-allowed" : "pointer",
                                            opacity: completing ? 0.65 : 1,
                                        }}
                                    >
                                        {completing ? "Confirming..." : "Confirm & Complete"}
                                    </button>
                                </div>
                            </div>
                        </div>
                    );
                })()}
            </Modal>

            {/* Invalid Turnover Reason Modal */}
            <Modal
                show={!!completeModal && invalidModal}
                onClose={() => !invalidating && setInvalidModal(false)}
                maxWidth="md"
                padding={0}
            >
                {completeModal && (
                    <div style={{ padding: 24 }}>
                        <h3 style={{ fontSize: 16, fontWeight: 800, color: "#991B1B", margin: "0 0 4px" }}>
                            Mark Turn Over as Invalid
                        </h3>
                        <p style={{ fontSize: 12, color: "#64748B", margin: "0 0 14px" }}>
                            Booking #{completeModal.booking_id} · Technician will be notified to edit and resubmit.
                        </p>

                        <div>
                            <label style={{ display: "block", fontSize: 12, fontWeight: 700, color: "#334155", marginBottom: 6 }}>
                                Reason <span style={{ color: "#DC2626" }}>*</span>
                            </label>
                            <textarea
                                className="input-field"
                                rows={3}
                                value={invalidReason}
                                onChange={(e) => setInvalidReason(e.target.value)}
                                placeholder="State what needs to be corrected (e.g., unclear proof photo, wrong amount)..."
                                style={{ width: "100%", fontSize: 13 }}
                            />
                        </div>

                        <div style={{ display: "flex", justifyContent: "flex-end", gap: 8, marginTop: 18 }}>
                            <button
                                type="button"
                                className="btn-secondary"
                                disabled={invalidating}
                                onClick={() => setInvalidModal(false)}
                            >
                                Back
                            </button>
                            <button
                                type="button"
                                disabled={invalidating || !invalidReason.trim()}
                                onClick={handleInvalidateTurnover}
                                style={{
                                    padding: "8px 16px",
                                    borderRadius: 10,
                                    border: "none",
                                    background: "#DC2626",
                                    color: "#FFFFFF",
                                    fontSize: 12,
                                    fontWeight: 700,
                                    cursor: invalidating || !invalidReason.trim() ? "not-allowed" : "pointer",
                                    opacity: invalidating || !invalidReason.trim() ? 0.6 : 1,
                                }}
                            >
                                {invalidating ? "Submitting..." : "Submit Invalid"}
                            </button>
                        </div>
                    </div>
                )}
            </Modal>

            {/* Review Failed Booking Modal (Manager / Super Admin) */}
            <Modal
                show={!!failedReviewModal}
                onClose={() => !reviewingFailed && setFailedReviewModal(null)}
                maxWidth="md"
                padding={0}
            >
                {failedReviewModal && (() => {
                    const fb = failedReviewModal.failed_booking || failedReviewModal.service_details?.failed_booking || {};
                    return (
                        <div style={{ padding: 24 }}>
                            <h3 style={{ fontSize: 16, fontWeight: 800, color: "#1E2F5F", margin: "0 0 4px" }}>
                                Review Failed Booking Report
                            </h3>
                            <p style={{ fontSize: 12, color: "#64748B", margin: "0 0 14px" }}>
                                Booking #{failedReviewModal.booking_id} · {failedReviewModal.client_name} ({failedReviewModal.service})
                            </p>

                            <div style={{ background: "#FEF2F2", border: "1px solid #FECACA", borderRadius: 10, padding: "12px 14px", marginBottom: 14, fontSize: 12 }}>
                                <div style={{ fontWeight: 700, color: "#991B1B", marginBottom: 4 }}>
                                    Technician&apos;s Failed Booking Reason
                                </div>
                                <div style={{ color: "#1E293B", whiteSpace: "pre-line" }}>
                                    {fb.reason || "No reason provided."}
                                </div>
                                <div style={{ fontSize: 11, color: "#64748B", marginTop: 6 }}>
                                    Submitted by: <strong>{fb.submitted_by_name || "Technician"}</strong> · Checklist: <strong>{failedReviewModal.checklist_status || "Completed"}</strong>
                                </div>
                            </div>

                            {fb.status === "Invalid" && fb.invalid_reason && (
                                <div style={{ background: "#FFFBEB", border: "1px solid #FDE68A", borderRadius: 8, padding: "8px 12px", marginBottom: 14, fontSize: 12, color: "#92400E" }}>
                                    <strong>Previous Invalid Notice:</strong> {fb.invalid_reason}
                                </div>
                            )}

                            <div style={{ marginBottom: 14 }}>
                                <label style={{ display: "block", fontSize: 12, fontWeight: 700, color: "#334155", marginBottom: 6 }}>
                                    Invalidity Notice Reason (required if selecting Invalid)
                                </label>
                                <textarea
                                    className="input-field"
                                    rows={3}
                                    value={failedInvalidReason}
                                    onChange={(e) => setFailedInvalidReason(e.target.value)}
                                    placeholder="Explain why the failed booking report is invalid (e.g. customer agreed earlier, follow up required)..."
                                    style={{ width: "100%", fontSize: 12 }}
                                />
                            </div>

                            <div style={{ fontSize: 11, color: "#64748B", marginBottom: 16 }}>
                                Choosing <strong>Valid</strong> will mark the booking as <strong>Cancelled</strong> and record the reservation booking fee in Sales &amp; Records. Choosing <strong>Invalid</strong> will notify the technician.
                            </div>

                            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", gap: 8, flexWrap: "wrap", paddingTop: 12, borderTop: "1px solid #F1F5F9" }}>
                                <button
                                    type="button"
                                    className="btn-secondary"
                                    disabled={reviewingFailed}
                                    onClick={() => setFailedReviewModal(null)}
                                >
                                    Close
                                </button>
                                <div style={{ display: "flex", gap: 8 }}>
                                    <button
                                        type="button"
                                        disabled={reviewingFailed || failedInvalidReason.trim().length < 3}
                                        onClick={() => handleReviewFailedBooking("invalid")}
                                        style={{
                                            padding: "8px 14px",
                                            borderRadius: 10,
                                            border: "1px solid #FDE68A",
                                            background: failedInvalidReason.trim().length < 3 ? "#F3F4F6" : "#FFFBEB",
                                            color: failedInvalidReason.trim().length < 3 ? "#9CA3AF" : "#B45309",
                                            fontSize: 12,
                                            fontWeight: 700,
                                            cursor: reviewingFailed || failedInvalidReason.trim().length < 3 ? "not-allowed" : "pointer",
                                        }}
                                    >
                                        {reviewingFailed ? "Saving..." : "Invalid (Notify Tech)"}
                                    </button>
                                    <button
                                        type="button"
                                        disabled={reviewingFailed}
                                        onClick={() => handleReviewFailedBooking("valid")}
                                        style={{
                                            padding: "8px 16px",
                                            borderRadius: 10,
                                            border: "none",
                                            background: "#DC2626",
                                            color: "#FFFFFF",
                                            fontSize: 12,
                                            fontWeight: 700,
                                            cursor: reviewingFailed ? "not-allowed" : "pointer",
                                        }}
                                    >
                                        {reviewingFailed ? "Saving..." : "Valid (Cancel Booking)"}
                                    </button>
                                </div>
                            </div>
                        </div>
                    );
                })()}
            </Modal>

            {/* Report Booking to Super Admin Modal */}
            <Modal
                show={!isSuperAdmin && !!reportModal && !reportConfirmModal}
                onClose={() => !reportingSubmitting && setReportModal(null)}
                maxWidth="md"
                padding={0}
            >
                {reportModal && (
                    <div style={{ padding: 24 }}>
                        <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", marginBottom: 14 }}>
                            <div>
                                <h3 style={{ fontSize: 16, fontWeight: 800, color: "#0F172A", margin: 0 }}>
                                    Report Booking #{reportModal.booking_id}
                                </h3>
                                <p style={{ fontSize: 12, color: "#64748B", margin: "4px 0 0" }}>
                                    Send a report to Super Admin regarding {reportModal.client_name}'s booking.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setReportModal(null)}
                                style={{ background: "none", border: "none", fontSize: 18, color: "#94A3B8", cursor: "pointer" }}
                            >
                                ✕
                            </button>
                        </div>

                        <div style={{ display: "flex", flexDirection: "column", gap: 12 }}>
                            <div>
                                <label style={{ display: "block", fontSize: 12, fontWeight: 700, color: "#334155", marginBottom: 4 }}>
                                    Subject / Issue <span style={{ color: "#DC2626" }}>*</span>
                                </label>
                                <input
                                    type="text"
                                    className="input-field"
                                    value={reportForm.subject}
                                    onChange={(e) => setReportForm((prev) => ({ ...prev, subject: e.target.value }))}
                                    placeholder="e.g., Payment discrepancy or service concern"
                                    style={{ width: "100%", fontSize: 13 }}
                                />
                            </div>
                            <div>
                                <label style={{ display: "block", fontSize: 12, fontWeight: 700, color: "#334155", marginBottom: 4 }}>
                                    Elaborate Situation <span style={{ color: "#DC2626" }}>*</span>
                                </label>
                                <textarea
                                    className="input-field"
                                    rows={4}
                                    value={reportForm.elaboration}
                                    onChange={(e) => setReportForm((prev) => ({ ...prev, elaboration: e.target.value }))}
                                    placeholder="Provide clear details of the situation for Super Admin..."
                                    style={{ width: "100%", fontSize: 13 }}
                                />
                            </div>
                        </div>

                        <div style={{ display: "flex", justifyContent: "flex-end", gap: 8, marginTop: 18 }}>
                            <button
                                type="button"
                                className="btn-secondary"
                                onClick={() => setReportModal(null)}
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                disabled={!reportForm.subject.trim() || !reportForm.elaboration.trim()}
                                onClick={() => setReportConfirmModal(true)}
                                style={{
                                    padding: "8px 16px",
                                    borderRadius: 10,
                                    border: "none",
                                    background: "#DC2626",
                                    color: "#FFFFFF",
                                    fontSize: 12,
                                    fontWeight: 700,
                                    cursor: !reportForm.subject.trim() || !reportForm.elaboration.trim() ? "not-allowed" : "pointer",
                                    opacity: !reportForm.subject.trim() || !reportForm.elaboration.trim() ? 0.6 : 1,
                                }}
                            >
                                Submit Report
                            </button>
                        </div>
                    </div>
                )}
            </Modal>

            {/* Report Confirmation Modal */}
            <Modal
                show={!isSuperAdmin && !!reportModal && reportConfirmModal}
                onClose={() => !reportingSubmitting && setReportConfirmModal(false)}
                maxWidth="sm"
                padding={0}
            >
                {reportModal && (
                    <div style={{ padding: 24 }}>
                        <h3 style={{ fontSize: 16, fontWeight: 800, color: "#0F172A", margin: "0 0 6px" }}>
                            Confirm Report Submission
                        </h3>
                        <p style={{ fontSize: 13, color: "#475569", margin: "0 0 14px", lineHeight: 1.5 }}>
                            Send this report for <strong>Booking #{reportModal.booking_id}</strong> to the Super Admin?
                        </p>
                        <div style={{ background: "#F8FAFC", border: "1px solid #E2E8F0", borderRadius: 10, padding: 12, fontSize: 12, color: "#334155", marginBottom: 18 }}>
                            <div style={{ fontWeight: 700, marginBottom: 4 }}>{reportForm.subject}</div>
                            <div style={{ color: "#64748B", whiteSpace: "pre-wrap" }}>{reportForm.elaboration}</div>
                        </div>
                        <div style={{ display: "flex", justifyContent: "flex-end", gap: 8 }}>
                            <button
                                type="button"
                                className="btn-secondary"
                                disabled={reportingSubmitting}
                                onClick={() => setReportConfirmModal(false)}
                            >
                                Back
                            </button>
                            <button
                                type="button"
                                disabled={reportingSubmitting}
                                onClick={handleReportSubmitConfirm}
                                style={{
                                    padding: "8px 16px",
                                    borderRadius: 10,
                                    border: "none",
                                    background: "#DC2626",
                                    color: "#FFFFFF",
                                    fontSize: 12,
                                    fontWeight: 700,
                                    cursor: reportingSubmitting ? "not-allowed" : "pointer",
                                }}
                            >
                                {reportingSubmitting ? "Sending..." : "Confirm & Send"}
                            </button>
                        </div>
                    </div>
                )}
            </Modal>

            {clientPanel && (
                <div
                    style={{
                        position: "fixed",
                        inset: 0,
                        zIndex: 500,
                        background: "rgba(0,0,0,0.4)",
                        backdropFilter: "blur(4px)",
                        display: "flex",
                        alignItems: "flex-start",
                        justifyContent: "flex-end",
                    }}
                    onClick={() => setClientPanel(null)}
                >
                    <div
                        style={{
                            width: 420,
                            height: "100vh",
                            background: "#fff",
                            borderLeft: "1px solid #E5E7EB",
                            overflow: "auto",
                            padding: 24,
                            animation: "slideInRight 0.25s ease",
                            boxShadow: "-8px 0 32px rgba(0,0,0,0.12)",
                        }}
                        onClick={(event) => event.stopPropagation()}
                    >
                        <div
                            style={{
                                display: "flex",
                                justifyContent: "space-between",
                                alignItems: "center",
                                marginBottom: 20,
                            }}
                        >
                            <h3
                                style={{
                                    fontSize: 16,
                                    fontWeight: 700,
                                    color: "#1E2F5F",
                                    margin: 0,
                                }}
                            >
                                Client Details
                            </h3>
                            <button
                                onClick={() => setClientPanel(null)}
                                style={{
                                    background: "none",
                                    border: "none",
                                    color: "#9CA3AF",
                                    cursor: "pointer",
                                    fontSize: 20,
                                }}
                            >
                                ✕
                            </button>
                        </div>

                        <div
                            style={{
                                background: "#F5F7FA",
                                borderRadius: 14,
                                padding: 16,
                                marginBottom: 16,
                            }}
                        >
                            <div
                                style={{
                                    display: "flex",
                                    gap: 12,
                                    alignItems: "center",
                                    marginBottom: 12,
                                }}
                            >
                                <div
                                    style={{
                                        width: 44,
                                        height: 44,
                                        borderRadius: 12,
                                        background:
                                            "linear-gradient(135deg,#3F7DFF,#1E2F5F)",
                                        display: "flex",
                                        alignItems: "center",
                                        justifyContent: "center",
                                        color: "#fff",
                                    }}
                                >
                                    <UserIcon size={20} color="#fff" />
                                </div>
                                <div>
                                    <p
                                        style={{
                                            fontSize: 15,
                                            fontWeight: 700,
                                            color: "#1E2F5F",
                                            margin: 0,
                                        }}
                                    >
                                        {clientPanel.client_name}
                                    </p>
                                    <p
                                        style={{
                                            fontSize: 12,
                                            color: "#9CA3AF",
                                            margin: "2px 0 0",
                                        }}
                                    >
                                        Client ID #{clientPanel.client_id}
                                    </p>
                                </div>
                            </div>
                            <div
                                style={{
                                    fontSize: 13,
                                    color: "#6B7280",
                                    lineHeight: 2.1,
                                }}
                            >
                                <p style={{ margin: 0, display: "flex", alignItems: "center", gap: 8 }}>
                                    <FileTextIcon size={14} color="#64748B" />
                                    <span>Service: <strong style={{ color: "#1E2F5F" }}>{clientPanel.service}</strong></span>
                                </p>
                                {Array.isArray(clientPanel.units_data) && clientPanel.units_data.length > 0 && (
                                    <p style={{ margin: 0, display: "flex", alignItems: "center", gap: 8 }}>
                                        <WrenchIcon size={14} color="#64748B" />
                                        <span>
                                            Unit:{" "}
                                            <strong style={{ color: "#1E2F5F" }}>
                                                {clientPanel.units_data.map((u, idx) => (
                                                    <span key={idx}>
                                                        {idx > 0 ? " | " : ""}
                                                        {u.brand ? `${u.brand} ` : ""}{u.unit_type || "AC"}{u.motor_type ? ` · ${u.motor_type}` : ""}{u.capacity ? ` · ${u.capacity}` : ""}
                                                    </span>
                                                ))}
                                            </strong>
                                        </span>
                                    </p>
                                )}
                                <p style={{ margin: 0, display: "flex", alignItems: "center", gap: 8 }}>
                                    <CalendarIcon size={14} color="#64748B" />
                                    <span>Scheduled: <strong style={{ color: "#1E2F5F" }}>{formatDateTime(clientPanel.scheduled_date)}</strong></span>
                                </p>
                                <p style={{ margin: 0, display: "flex", alignItems: "center", gap: 8 }}>
                                    <PhoneIcon size={14} color="#64748B" />
                                    <span>Contact: <strong style={{ color: "#1E2F5F" }}>{clientPanel.client_contact_number || "Not provided"}</strong></span>
                                </p>
                                <p style={{ margin: 0, display: "flex", alignItems: "center", gap: 8 }}>
                                    <MailIcon size={14} color="#64748B" />
                                    <span>Email: <strong style={{ color: "#1E2F5F" }}>{clientPanel.client_email || "Not provided"}</strong></span>
                                </p>
                                <p style={{ margin: 0, display: "flex", alignItems: "center", gap: 8 }}>
                                    <MapPinIcon size={14} color="#64748B" />
                                    <span>Address: <strong style={{ color: "#1E2F5F" }}>{clientPanel.client_address || "Not provided"}</strong></span>
                                </p>
                                <p style={{ margin: 0, display: "flex", alignItems: "center", gap: 8 }}>
                                    <CreditCardIcon size={14} color="#64748B" />
                                    <span>Payment: <strong style={{ color: "#1E2F5F" }}>{clientPanel.payment_status}{clientPanel.amount_paid ? ` · ${formatCurrency(clientPanel.amount_paid)}` : ""}</strong></span>
                                </p>
                                {(clientPanel.turnover_submitted_by_name || clientPanel.payment_turnover?.collected_by_tech_name) && (
                                    <p style={{ margin: 0, display: "flex", alignItems: "center", gap: 8 }}>
                                        <UserIcon size={14} color="#64748B" />
                                        <span>
                                            Turnover Submitted By:{" "}
                                            <strong style={{ color: "#1E2F5F" }}>
                                                {clientPanel.turnover_submitted_by_name || clientPanel.payment_turnover?.collected_by_tech_name}
                                            </strong>
                                        </span>
                                    </p>
                                )}
                                <div style={{ margin: 0, display: "flex", alignItems: "flex-start", gap: 8 }}>
                                    <WrenchIcon size={14} color="#64748B" style={{ marginTop: 2, flexShrink: 0 }} />
                                    <div style={{ display: "flex", flexDirection: "column", gap: 4, flex: 1, minWidth: 0 }}>
                                        <span>Assigned Team &amp; Tech:</span>
                                        {clientPanel.is_ocular_inspection && Array.isArray(clientPanel.ocular_personnel) && clientPanel.ocular_personnel.length > 0 ? (
                                            <div style={{ display: "flex", flexDirection: "column", gap: 3 }}>
                                                {clientPanel.ocular_personnel.map((person, idx) => (
                                                    <div key={person.user_id || idx} style={{ display: "flex", alignItems: "center", gap: 6, fontSize: 12, fontWeight: 700, color: "#1E2F5F" }}>
                                                        <span>{person.name || person.full_name || "Staff"}</span>
                                                        <span style={{ fontSize: 9.5, fontWeight: 700, background: "#EAF2FF", color: "#2563EB", padding: "1px 5px", borderRadius: 4, textTransform: "uppercase" }}>
                                                            {Number(person.role_id) === 3 || person.personnel_role === "admin_assistant" ? "Admin Asst" : "Tech"}
                                                        </span>
                                                    </div>
                                                ))}
                                            </div>
                                        ) : clientPanel.lead_technician_name || clientPanel.assigned_tech_name ? (
                                            <div style={{ display: "flex", flexDirection: "column", gap: 4 }}>
                                                {buildAssignedTechRows(clientPanel).map((tech, idx) => {
                                                    const isLead = tech.tone === "lead";
                                                    const isAsst = tech.tone === "assistant";
                                                    return (
                                                        <div
                                                            key={`${tech.name}-${idx}`}
                                                            style={{
                                                                display: "flex",
                                                                alignItems: "center",
                                                                gap: 6,
                                                                fontSize: 12,
                                                                fontWeight: 600,
                                                                color: isLead ? "#1E40AF" : isAsst ? "#065F46" : "#334155",
                                                            }}
                                                        >
                                                            <UserIcon
                                                                size={13}
                                                                color={isLead ? "#2563EB" : isAsst ? "#059669" : "#64748B"}
                                                            />
                                                            <span>{tech.name}</span>
                                                            <span
                                                                style={{
                                                                    fontSize: 10,
                                                                    fontWeight: 700,
                                                                    background: isLead ? "#DBEAFE" : isAsst ? "#D1FAE5" : "#F1F5F9",
                                                                    color: isLead ? "#1D4ED8" : isAsst ? "#047857" : "#475569",
                                                                    padding: "1px 6px",
                                                                    borderRadius: 5,
                                                                }}
                                                            >
                                                                {tech.badge}
                                                            </span>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        ) : (
                                            <strong style={{ color: "#64748B" }}>Unassigned</strong>
                                        )}
                                    </div>
                                </div>
                            </div>
                        </div>

                        {clientPanel.booking_status === "Completed" && clientPanel.maintenance_reminder && (
                            <MaintenanceReminderCountdown
                                reminder={clientPanel.maintenance_reminder}
                                variant="drawer"
                            />
                        )}

                        {clientPanel.rating != null ? (
                            <div
                                style={{
                                    background: "#FFFBEB",
                                    border: "1px solid #FDE68A",
                                    borderRadius: 14,
                                    padding: 14,
                                    marginBottom: 16,
                                }}
                            >
                                <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: 4 }}>
                                    <span style={{ fontSize: 11, fontWeight: 700, color: "#92400E", textTransform: "uppercase" }}>
                                        Customer Rating &amp; Feedback
                                    </span>
                                    <span style={{ fontSize: 13, fontWeight: 800, color: "#D97706" }}>
                                        {"★".repeat(Number(clientPanel.rating))}{"☆".repeat(Math.max(0, 5 - Number(clientPanel.rating)))} ({clientPanel.rating}/5)
                                    </span>
                                </div>
                                {clientPanel.feedback && (
                                    <p style={{ margin: 0, fontSize: 12, color: "#78350F", fontStyle: "italic" }}>
                                        "{clientPanel.feedback}"
                                    </p>
                                )}
                            </div>
                        ) : (clientPanel.booking_status === "Completed" || clientPanel.booking_status === "Partially Completed") ? (
                            <div
                                style={{
                                    background: "#F8FAFC",
                                    border: "1px dashed #CBD5E1",
                                    borderRadius: 14,
                                    padding: "12px 14px",
                                    marginBottom: 16,
                                    display: "flex",
                                    justifyContent: "space-between",
                                    alignItems: "center"
                                }}
                            >
                                <span style={{ fontSize: 11, fontWeight: 700, color: "#64748B", textTransform: "uppercase" }}>
                                    Customer Rating &amp; Feedback
                                </span>
                                <span style={{ fontSize: 12, fontWeight: 600, color: "#94A3B8", display: "inline-flex", alignItems: "center", gap: 3 }}>
                                    <span>☆</span> Not Rated Yet
                                </span>
                            </div>
                        ) : null}

                        {clientHistory.length > 0 && (
                            <div>
                                <p
                                    style={{
                                        fontSize: 11,
                                        fontWeight: 600,
                                        color: "#6B7280",
                                        textTransform: "uppercase",
                                        letterSpacing: "0.05em",
                                        marginBottom: 10,
                                    }}
                                >
                                    Booking History
                                </p>
                                {clientHistory.map((booking) => (
                                    <div
                                        key={booking.booking_id}
                                        style={{
                                            background: "#F5F7FA",
                                            borderRadius: 12,
                                            padding: 12,
                                            marginBottom: 8,
                                        }}
                                    >
                                        <div
                                            style={{
                                                display: "flex",
                                                justifyContent: "space-between",
                                                alignItems: "flex-start",
                                                gap: 8,
                                            }}
                                        >
                                            <div>
                                                <p
                                                    style={{
                                                        fontSize: 11,
                                                        color: "#3F7DFF",
                                                        fontWeight: 600,
                                                        margin: 0,
                                                    }}
                                                >
                                                    #{booking.booking_id}
                                                </p>
                                                <p
                                                    style={{
                                                        fontSize: 12,
                                                        color: "#1E2F5F",
                                                        marginTop: 2,
                                                    }}
                                                >
                                                    {booking.service}
                                                </p>
                                                <p
                                                    style={{
                                                        fontSize: 11,
                                                        color: "#9CA3AF",
                                                        marginTop: 2,
                                                    }}
                                                >
                                                    {formatDateTime(
                                                        booking.scheduled_date,
                                                    )}
                                                </p>
                                                {booking.booking_status === "Completed" && booking.maintenance_reminder && (
                                                    <MaintenanceReminderCountdown
                                                        reminder={booking.maintenance_reminder}
                                                        variant="table"
                                                    />
                                                )}
                                            </div>
                                            <StatusBadge
                                                status={booking.booking_status}
                                            />
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            )}
            {/* Disabled Dates Management Modal */}
            <Modal
                show={disabledDatesModal}
                onClose={() => setDisabledDatesModal(false)}
                maxWidth="lg"
            >
                <div style={{ padding: 24 }}>
                    <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: 16 }}>
                        <div>
                            <h3 style={{ fontSize: 16, fontWeight: 700, color: "#111827", margin: 0 }}>
                                Disabled Booking Dates
                            </h3>
                            <p style={{ fontSize: 12, color: "#6B7280", margin: "4px 0 0" }}>
                                Close dates for holidays or occasions. Customers cannot book on these dates.
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setDisabledDatesModal(false)}
                            style={{
                                background: "none",
                                border: "none",
                                fontSize: 18,
                                color: "#9CA3AF",
                                cursor: "pointer",
                                padding: 4,
                            }}
                        >
                            ✕
                        </button>
                    </div>

                    {/* Add Form */}
                    <form onSubmit={handleAddDisabledDate} style={{ background: "#F9FAFB", padding: 14, borderRadius: 10, border: "1px solid #E5E7EB", marginBottom: 18 }}>
                        <div style={{ display: "grid", gridTemplateColumns: "1fr 1.5fr auto", gap: 10, alignItems: "end" }}>
                            <div>
                                <label style={{ display: "block", fontSize: 11, fontWeight: 600, color: "#4B5563", marginBottom: 4 }}>
                                    Date
                                </label>
                                <input
                                    type="date"
                                    value={disabledDateForm.date}
                                    onChange={(e) => setDisabledDateForm(prev => ({ ...prev, date: e.target.value }))}
                                    style={{
                                        width: "100%",
                                        fontSize: 13,
                                        padding: "7px 10px",
                                        borderRadius: 8,
                                        border: "1px solid #D1D5DB",
                                        background: "#FFF",
                                    }}
                                    required
                                />
                            </div>
                            <div>
                                <label style={{ display: "block", fontSize: 11, fontWeight: 600, color: "#4B5563", marginBottom: 4 }}>
                                    Reason (e.g. Holiday, Maintenance)
                                </label>
                                <input
                                    type="text"
                                    placeholder="Optional reason"
                                    value={disabledDateForm.reason}
                                    onChange={(e) => setDisabledDateForm(prev => ({ ...prev, reason: e.target.value }))}
                                    style={{
                                        width: "100%",
                                        fontSize: 13,
                                        padding: "7px 10px",
                                        borderRadius: 8,
                                        border: "1px solid #D1D5DB",
                                        background: "#FFF",
                                    }}
                                />
                            </div>
                            <button
                                type="submit"
                                disabled={savingDisabledDate}
                                className="btn-primary"
                                style={{ padding: "8px 16px", fontSize: 12, height: 35, whiteSpace: "nowrap" }}
                            >
                                {savingDisabledDate ? "Saving..." : "Disable Date"}
                            </button>
                        </div>
                    </form>

                    {/* List */}
                    <div>
                        <h4 style={{ fontSize: 12, fontWeight: 700, color: "#374151", marginBottom: 8 }}>
                            Current Disabled Dates ({disabledDatesList.length})
                        </h4>
                        {loadingDisabledDates ? (
                            <p style={{ fontSize: 12, color: "#9CA3AF" }}>Loading...</p>
                        ) : disabledDatesList.length === 0 ? (
                            <div style={{ textAlign: "center", padding: 20, color: "#9CA3AF", fontSize: 12, border: "1px dashed #E5E7EB", borderRadius: 8 }}>
                                No disabled dates yet. Standard days (except Sundays) are open.
                            </div>
                        ) : (
                            <div style={{ maxHeight: 240, overflowY: "auto", display: "flex", flexDirection: "column", gap: 6 }}>
                                {disabledDatesList.map((item) => (
                                    <div
                                        key={item.disabled_date_id}
                                        style={{
                                            display: "flex",
                                            justifyContent: "space-between",
                                            alignItems: "center",
                                            padding: "8px 12px",
                                            background: "#FFF",
                                            border: "1px solid #E5E7EB",
                                            borderRadius: 8,
                                            fontSize: 12,
                                        }}
                                    >
                                        <div>
                                            <span style={{ fontWeight: 700, color: "#1F2937", marginRight: 8 }}>
                                                {item.disabled_date}
                                            </span>
                                            <span style={{ color: "#6B7280" }}>
                                                — {item.reason || "No operation"}
                                            </span>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => handleRemoveDisabledDate(item.disabled_date_id)}
                                            style={{
                                                background: "none",
                                                border: "1px solid #FECACA",
                                                color: "#DC2626",
                                                borderRadius: 6,
                                                padding: "3px 8px",
                                                fontSize: 11,
                                                fontWeight: 600,
                                                cursor: "pointer",
                                            }}
                                        >
                                            Remove
                                        </button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </Modal>
            {/* Standalone Pick Up / Delivery AC Unit Order Confirmation Modal */}
            <Modal
                show={!!confirmOrderModal}
                onClose={() => !confirmingOrder && setConfirmOrderModal(null)}
                maxWidth="md"
            >
                {confirmOrderModal && (
                    <form onSubmit={handleConfirmStandaloneOrder} style={{ padding: 24 }}>
                        <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", marginBottom: 14 }}>
                            <div>
                                <h3 style={{ fontSize: 16, fontWeight: 800, color: "#0F172A", margin: 0 }}>
                                    Confirm AC Unit Purchase #{confirmOrderModal.order_id}
                                </h3>
                                <p style={{ fontSize: 12, color: "#64748B", margin: "4px 0 0" }}>
                                    {confirmOrderModal.customer_name || "Customer"} · {confirmOrderModal.fulfillment_type === "pickup" ? "Store Pick Up" : "Delivery"}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => !confirmingOrder && setConfirmOrderModal(null)}
                                style={{ background: "none", border: "none", fontSize: 18, color: "#94A3B8", cursor: "pointer" }}
                            >
                                ✕
                            </button>
                        </div>

                        <div style={{ background: "#F8FAFC", border: "1px solid #E2E8F0", borderRadius: 10, padding: 12, fontSize: 12, marginBottom: 14 }}>
                            <div style={{ fontWeight: 700, color: "#1E2F5F", marginBottom: 4 }}>
                                {confirmOrderModal.unit_brand} {confirmOrderModal.unit_model} ({confirmOrderModal.unit_horsepower} HP · {confirmOrderModal.unit_ac_type})
                            </div>
                            <div style={{ display: "flex", justifyContent: "space-between", color: "#475569" }}>
                                <span>Unit Price:</span>
                                <strong>{formatCurrency(confirmOrderModal.unit_price)}</strong>
                            </div>
                            <div style={{ display: "flex", justifyContent: "space-between", color: "#2563EB" }}>
                                <span>Down Payment Paid:</span>
                                <strong>- {formatCurrency(confirmOrderModal.down_payment)}</strong>
                            </div>
                            <div style={{ display: "flex", justifyContent: "space-between", color: "#15803D", fontWeight: 700, marginTop: 4, paddingTop: 4, borderTop: "1px dashed #CBD5E1" }}>
                                <span>Remaining Unit Balance ({confirmOrderModal.payment_method}):</span>
                                <span>{formatCurrency(confirmOrderModal.remaining_balance)}</span>
                            </div>
                        </div>

                        <div style={{ display: "flex", flexDirection: "column", gap: 12 }}>
                            {confirmOrderModal.fulfillment_type === "delivery" && (
                                <div>
                                    <label htmlFor="standalone-order-delivery-fee" style={{ display: "block", fontSize: 12, fontWeight: 700, color: "#334155", marginBottom: 4 }}>
                                        Delivery Fee (₱) *
                                    </label>
                                    <input
                                        id="standalone-order-delivery-fee"
                                        name="delivery_fee"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        required
                                        className="input-field"
                                        value={confirmOrderForm.delivery_fee}
                                        onChange={(e) => setConfirmOrderForm((p) => ({ ...p, delivery_fee: e.target.value }))}
                                    />
                                </div>
                            )}

                            <div>
                                <label htmlFor="standalone-order-receipt" style={{ display: "block", fontSize: 12, fontWeight: 700, color: "#334155", marginBottom: 4 }}>
                                    Upload Official Receipt Picture *
                                </label>
                                <input
                                    id="standalone-order-receipt"
                                    name="purchase_receipt_image"
                                    type="file"
                                    accept="image/*"
                                    required
                                    className="input-field"
                                    style={{ fontSize: 12, padding: "6px 10px" }}
                                    onChange={(e) => {
                                        const f = e.target.files?.[0] || null;
                                        setConfirmOrderReceiptFile(f);
                                        setConfirmOrderReceiptPreview(f ? URL.createObjectURL(f) : "");
                                    }}
                                />
                                {confirmOrderReceiptPreview && (
                                    <img
                                        src={confirmOrderReceiptPreview}
                                        alt="Receipt preview"
                                        style={{ marginTop: 8, maxHeight: 130, borderRadius: 8, border: "1px solid #CBD5E1", objectFit: "contain" }}
                                    />
                                )}
                            </div>
                        </div>

                        <div style={{ display: "flex", justifyContent: "flex-end", gap: 8, marginTop: 18 }}>
                            <button
                                type="button"
                                className="btn-secondary"
                                disabled={confirmingOrder}
                                onClick={() => setConfirmOrderModal(null)}
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                className="btn-primary"
                                style={{ background: "#16A34A" }}
                                disabled={confirmingOrder}
                            >
                                {confirmingOrder ? "Confirming..." : "Confirm Purchase & Receipt"}
                            </button>
                        </div>
                    </form>
                )}
            </Modal>

            {/* Super Admin: Review Report Submitted by Manager Modal */}
            <Modal
                show={isSuperAdmin && !!reviewReportModal}
                onClose={() => setReviewReportModal(null)}
                maxWidth="md"
                padding={0}
            >
                {reviewReportModal && (() => {
                    const reports = Array.isArray(reviewReportModal.manager_reports)
                        ? [...reviewReportModal.manager_reports].reverse()
                        : [];
                    const hasUnreviewedReports = reports.some((r) => !r?.reviewed_at);
                    return (
                        <div style={{ padding: 24 }}>
                            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", marginBottom: 14 }}>
                                <div>
                                    <h3 style={{ fontSize: 16, fontWeight: 800, color: "#0F172A", margin: 0 }}>
                                        Manager Report — Booking #{reviewReportModal.booking_id}
                                    </h3>
                                    <p style={{ fontSize: 12, color: "#64748B", margin: "4px 0 0" }}>
                                        {reviewReportModal.client_name} · {reviewReportModal.service}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setReviewReportModal(null)}
                                    style={{ background: "none", border: "none", fontSize: 18, color: "#94A3B8", cursor: "pointer" }}
                                >
                                    ✕
                                </button>
                            </div>

                            {reports.length === 0 ? (
                                <div
                                    style={{
                                        padding: 24,
                                        borderRadius: 12,
                                        background: "#F8FAFC",
                                        border: "1px dashed #CBD5E1",
                                        textAlign: "center",
                                        fontSize: 12.5,
                                        color: "#64748B",
                                    }}
                                >
                                    No report has been submitted by the manager for this booking yet.
                                </div>
                            ) : (
                                <div style={{ display: "flex", flexDirection: "column", gap: 10, maxHeight: 360, overflowY: "auto" }}>
                                    {reports.map((rep, idx) => (
                                        <div
                                            key={`${rep.reported_at || idx}-${idx}`}
                                            style={{
                                                padding: 14,
                                                borderRadius: 12,
                                                background: rep.reviewed_at ? "#F8FAFC" : "#FFFBEB",
                                                border: rep.reviewed_at ? "1px solid #E2E8F0" : "1px solid #FDE68A",
                                            }}
                                        >
                                            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", gap: 8, marginBottom: 6 }}>
                                                <div style={{ display: "flex", alignItems: "center", gap: 6, flexWrap: "wrap" }}>
                                                    <span style={{ fontSize: 13.5, fontWeight: 800, color: rep.reviewed_at ? "#0F172A" : "#92400E" }}>
                                                        {rep.subject || "Report"}
                                                    </span>
                                                    {rep.reviewed_at && (
                                                        <span
                                                            style={{
                                                                fontSize: 10,
                                                                fontWeight: 700,
                                                                padding: "2px 6px",
                                                                borderRadius: 999,
                                                                background: "#ECFDF5",
                                                                color: "#059669",
                                                                border: "1px solid #A7F3D0",
                                                            }}
                                                        >
                                                            Confirmed
                                                        </span>
                                                    )}
                                                </div>
                                                {rep.reported_at && (
                                                    <span style={{ fontSize: 10.5, color: rep.reviewed_at ? "#64748B" : "#B45309", whiteSpace: "nowrap" }}>
                                                        {formatDateTime(rep.reported_at)}
                                                    </span>
                                                )}
                                            </div>
                                            <p style={{ margin: "0 0 8px", fontSize: 12.5, color: "#1E293B", whiteSpace: "pre-wrap", lineHeight: 1.5 }}>
                                                {rep.details}
                                            </p>
                                            <div style={{ fontSize: 11, color: rep.reviewed_at ? "#64748B" : "#78350F", fontWeight: 600 }}>
                                                Submitted by: {rep.reported_by_name || "Manager"}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}

                            <div style={{ display: "flex", justifyContent: "flex-end", gap: 8, marginTop: 18 }}>
                                <button
                                    type="button"
                                    className="btn-secondary"
                                    onClick={() => setReviewReportModal(null)}
                                    disabled={confirmingReportReview}
                                >
                                    Close
                                </button>
                                {hasUnreviewedReports && (
                                    <button
                                        type="button"
                                        className="btn-primary"
                                        onClick={handleConfirmReportReview}
                                        disabled={confirmingReportReview}
                                    >
                                        {confirmingReportReview ? "Confirming..." : "Confirm"}
                                    </button>
                                )}
                            </div>
                        </div>
                    );
                })()}
            </Modal>

            {/* Customer Uploaded Receipt / Payment Proof Lightbox */}
            {receiptLightbox && (() => {
                const proofs = receiptLightbox.proofs || [];
                const activeProof = proofs[receiptLightbox.activeIndex || 0] || proofs[0];
                if (!activeProof) return null;
                return (
                    <div
                        onClick={() => setReceiptLightbox(null)}
                        style={{
                            position: "fixed",
                            inset: 0,
                            zIndex: 10050,
                            background: "rgba(15, 23, 42, 0.72)",
                            backdropFilter: "blur(3px)",
                            display: "flex",
                            alignItems: "center",
                            justifyContent: "center",
                            padding: 20,
                        }}
                    >
                        <div
                            onClick={(e) => e.stopPropagation()}
                            style={{
                                width: "100%",
                                maxWidth: 540,
                                background: "#FFFFFF",
                                borderRadius: 16,
                                overflow: "hidden",
                                boxShadow: "0 24px 60px rgba(15, 23, 42, 0.35)",
                            }}
                        >
                            <div
                                style={{
                                    display: "flex",
                                    alignItems: "center",
                                    justifyContent: "space-between",
                                    padding: "14px 18px",
                                    borderBottom: "1px solid #E2E8F0",
                                }}
                            >
                                <div>
                                    <div style={{ fontSize: 15, fontWeight: 800, color: "#1E2F5F" }}>
                                        Customer Payment Proof
                                    </div>
                                    <div style={{ fontSize: 11.5, color: "#64748B", marginTop: 2 }}>
                                        Booking #{receiptLightbox.bookingId} · {receiptLightbox.clientName}
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setReceiptLightbox(null)}
                                    style={{
                                        border: "none",
                                        background: "#F1F5F9",
                                        color: "#475569",
                                        width: 30,
                                        height: 30,
                                        borderRadius: 8,
                                        fontSize: 16,
                                        fontWeight: 700,
                                        cursor: "pointer",
                                    }}
                                >
                                    ×
                                </button>
                            </div>

                            {proofs.length > 1 && (
                                <div style={{ display: "flex", gap: 6, padding: "10px 18px 0", flexWrap: "wrap" }}>
                                    {proofs.map((pf, i) => {
                                        const isActive = i === (receiptLightbox.activeIndex || 0);
                                        return (
                                            <button
                                                key={pf.payment_id || i}
                                                type="button"
                                                onClick={() => setReceiptLightbox((prev) => ({ ...prev, activeIndex: i }))}
                                                style={{
                                                    padding: "4px 10px",
                                                    borderRadius: 8,
                                                    border: `1px solid ${isActive ? "#2563EB" : "#E2E8F0"}`,
                                                    background: isActive ? "#EFF6FF" : "#FFFFFF",
                                                    color: isActive ? "#1D4ED8" : "#475569",
                                                    fontSize: 11,
                                                    fontWeight: 700,
                                                    cursor: "pointer",
                                                }}
                                            >
                                                {pf.payment_type || `Receipt #${i + 1}`}
                                            </button>
                                        );
                                    })}
                                </div>
                            )}

                            <div style={{ padding: 18 }}>
                                <div
                                    style={{
                                        background: "#F8FAFC",
                                        border: "1px solid #E2E8F0",
                                        borderRadius: 12,
                                        padding: 10,
                                        display: "flex",
                                        alignItems: "center",
                                        justifyContent: "center",
                                        minHeight: 220,
                                        maxHeight: "60vh",
                                        overflow: "auto",
                                    }}
                                >
                                    <img
                                        src={activeProof.receipt_url}
                                        alt="Customer uploaded payment receipt"
                                        style={{ maxWidth: "100%", maxHeight: "56vh", borderRadius: 8, objectFit: "contain" }}
                                    />
                                </div>

                                <div
                                    style={{
                                        marginTop: 12,
                                        display: "grid",
                                        gridTemplateColumns: "1fr 1fr",
                                        gap: 8,
                                        fontSize: 11.5,
                                        background: "#F8FAFC",
                                        border: "1px solid #E2E8F0",
                                        borderRadius: 10,
                                        padding: "10px 12px",
                                    }}
                                >
                                    <div>
                                        <span style={{ color: "#64748B" }}>Amount: </span>
                                        <strong style={{ color: "#0F172A" }}>{formatCurrency(activeProof.amount_paid)}</strong>
                                    </div>
                                    <div>
                                        <span style={{ color: "#64748B" }}>Reference: </span>
                                        <strong style={{ color: "#0F172A" }}>{activeProof.reference_number || "—"}</strong>
                                    </div>
                                    {(activeProof.sender_name || activeProof.sender_number) && (
                                        <div style={{ gridColumn: "1 / -1" }}>
                                            <span style={{ color: "#64748B" }}>Sender: </span>
                                            <strong style={{ color: "#0F172A" }}>
                                                {[activeProof.sender_name, activeProof.sender_number].filter(Boolean).join(" · ")}
                                            </strong>
                                        </div>
                                    )}
                                </div>

                                <div style={{ display: "flex", justifyContent: "flex-end", gap: 8, marginTop: 14 }}>
                                    <a
                                        href={activeProof.receipt_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="btn-secondary"
                                        style={{ textDecoration: "none", fontSize: 12, padding: "7px 14px" }}
                                    >
                                        Open Full Image
                                    </a>
                                    <button
                                        type="button"
                                        className="btn-primary"
                                        style={{ fontSize: 12, padding: "7px 16px" }}
                                        onClick={() => setReceiptLightbox(null)}
                                    >
                                        Close
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                );
            })()}

            {/* Schedule Deliver & Install Modal */}
            <Modal
                open={Boolean(scheduleOrderModal)}
                onCancel={() => !schedulingOrder && setScheduleOrderModal(null)}
                onClose={() => !schedulingOrder && setScheduleOrderModal(null)}
                title={`Schedule Deliver & Install — Order #${scheduleOrderModal?.order_id ?? ""}`}
                subtitle={
                    scheduleOrderModal
                        ? `${scheduleOrderModal.customer_name || "Customer"} · ${scheduleOrderModal.unit_brand || scheduleOrderModal.brand} ${scheduleOrderModal.unit_model || scheduleOrderModal.model || ""}`
                        : undefined
                }
                maxWidth={680}
            >
                {scheduleOrderModal && (() => {
                    const selectedDate = scheduleOrderForm.scheduled_date;
                    const ocularLeadId = scheduleOrderModal.ocular_lead_technician_id
                        ? Number(scheduleOrderModal.ocular_lead_technician_id)
                        : null;
                    const leadTechObj = technicians.find(
                        (t) => Number(t.user_id) === Number(scheduleOrderForm.lead_technician_id),
                    );
                    const leadUnavail = getTechUnavailableStatusOnDate(leadTechObj, selectedDate);
                    const selectedExtraIds = Array.isArray(scheduleOrderForm.additional_technician_ids)
                        ? scheduleOrderForm.additional_technician_ids.map(String)
                        : [];
                    const additionalTechChoices = technicians.filter(
                        (t) =>
                            String(t.user_id) !== String(scheduleOrderForm.lead_technician_id) &&
                            String(t.user_id) !== String(scheduleOrderForm.assistant_technician_id),
                    );
                    const toggleAdditionalTech = (techId) => {
                        const key = String(techId);
                        setScheduleOrderForm((p) => {
                            const cur = Array.isArray(p.additional_technician_ids)
                                ? p.additional_technician_ids.map(String)
                                : [];
                            const next = cur.includes(key)
                                ? cur.filter((id) => id !== key)
                                : [...cur, key];
                            return { ...p, additional_technician_ids: next };
                        });
                    };

                    return (
                        <form onSubmit={handleScheduleOrderSubmit} style={{ display: "flex", flexDirection: "column", gap: 14 }}>
                            <BookingCalendarPicker
                                compact
                                value={scheduleOrderForm.scheduled_date}
                                onChange={(ymd) =>
                                    setScheduleOrderForm((p) => ({
                                        ...p,
                                        scheduled_date: ymd,
                                        additional_technician_ids: (
                                            p.additional_technician_ids || []
                                        ).filter((id) => {
                                            const tObj = technicians.find(
                                                (t) => String(t.user_id) === String(id),
                                            );
                                            return !getTechUnavailableStatusOnDate(tObj, ymd);
                                        }),
                                    }))
                                }
                                scheduleConfig={scheduleConfig}
                                minDate={getTodayLocalYmd()}
                                onError={(msg) => addToast(msg, "error")}
                            />

                            <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 10 }}>
                                <div>
                                    <label className="section-label" style={{ display: "block", marginBottom: 4 }}>
                                        Arrival Time
                                    </label>
                                    <select
                                        value={scheduleOrderForm.preferred_time}
                                        onChange={(e) =>
                                            setScheduleOrderForm((p) => ({ ...p, preferred_time: e.target.value }))
                                        }
                                        className="input-field"
                                        style={{ fontSize: 12 }}
                                    >
                                        {scheduleSlots.allSlots.map((slot) => (
                                            <option key={slot.id} value={slot.time}>
                                                {slot.label} ({slot.badge})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="section-label" style={{ display: "block", marginBottom: 4 }}>
                                        Delivery Fee (₱)
                                    </label>
                                    <input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={scheduleOrderForm.delivery_fee}
                                        onChange={(e) =>
                                            setScheduleOrderForm((p) => ({ ...p, delivery_fee: e.target.value }))
                                        }
                                        className="input-field"
                                        style={{ fontSize: 12 }}
                                    />
                                </div>
                            </div>

                            <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 10 }}>
                                <div>
                                    <label className="section-label" style={{ display: "block", marginBottom: 4 }}>
                                        {ocularLeadId ? "Lead Technician (Ocular Tech)" : "Lead Technician"}
                                    </label>
                                    <select
                                        value={scheduleOrderForm.lead_technician_id}
                                        onChange={(e) => {
                                            const nextLead = e.target.value;
                                            setScheduleOrderForm((p) => ({
                                                ...p,
                                                lead_technician_id: nextLead,
                                                assistant_technician_id:
                                                    String(p.assistant_technician_id) === String(nextLead)
                                                        ? ""
                                                        : p.assistant_technician_id,
                                                additional_technician_ids: (
                                                    p.additional_technician_ids || []
                                                ).filter((id) => String(id) !== String(nextLead)),
                                                override_unavailable: false,
                                                override_reason: "",
                                            }));
                                        }}
                                        className="input-field"
                                        style={{ fontSize: 12 }}
                                    >
                                        <option value="">Select Lead Technician</option>
                                        {technicians.map((t) => {
                                            const st = getTechUnavailableStatusOnDate(t, selectedDate);
                                            const isOcular = ocularLeadId && Number(t.user_id) === ocularLeadId;
                                            return (
                                                <option
                                                    key={t.user_id}
                                                    value={t.user_id}
                                                    disabled={Boolean(st) && !isOcular && !scheduleOrderForm.override_unavailable}
                                                >
                                                    {t.full_name}
                                                    {isOcular ? " ★ Ocular Tech" : ""}
                                                    {st ? ` (${st.status})` : ""}
                                                </option>
                                            );
                                        })}
                                    </select>
                                </div>
                                <div>
                                    <label className="section-label" style={{ display: "block", marginBottom: 4 }}>
                                        Assistant Technician (Optional)
                                    </label>
                                    <select
                                        value={scheduleOrderForm.assistant_technician_id}
                                        onChange={(e) => {
                                            const nextAsst = e.target.value;
                                            setScheduleOrderForm((p) => ({
                                                ...p,
                                                assistant_technician_id: nextAsst,
                                                additional_technician_ids: (
                                                    p.additional_technician_ids || []
                                                ).filter((id) => String(id) !== String(nextAsst)),
                                            }));
                                        }}
                                        className="input-field"
                                        style={{ fontSize: 12 }}
                                    >
                                        <option value="">None</option>
                                        {technicians
                                            .filter((t) => String(t.user_id) !== String(scheduleOrderForm.lead_technician_id))
                                            .map((t) => {
                                                const st = getTechUnavailableStatusOnDate(t, selectedDate);
                                                return (
                                                    <option key={t.user_id} value={t.user_id} disabled={Boolean(st)}>
                                                        {t.full_name}
                                                        {st ? ` — ${st.status}` : ""}
                                                    </option>
                                                );
                                            })}
                                    </select>
                                </div>
                            </div>

                            {additionalTechChoices.length > 0 && (
                                <div>
                                    <label className="section-label" style={{ display: "block", marginBottom: 6 }}>
                                        Additional Technicians (Optional)
                                        {selectedExtraIds.length > 0 && (
                                            <span style={{ marginLeft: 6, color: "#2563EB", fontWeight: 700 }}>
                                                · {selectedExtraIds.length} selected
                                            </span>
                                        )}
                                    </label>
                                    <div style={{ display: "flex", flexWrap: "wrap", gap: 6 }}>
                                        {additionalTechChoices.map((t) => {
                                            const st = getTechUnavailableStatusOnDate(t, selectedDate);
                                            const isSelected = selectedExtraIds.includes(String(t.user_id));
                                            const isDisabled = Boolean(st) && !isSelected;
                                            return (
                                                <button
                                                    key={t.user_id}
                                                    type="button"
                                                    disabled={isDisabled}
                                                    onClick={() => toggleAdditionalTech(t.user_id)}
                                                    style={{
                                                        padding: "5px 10px",
                                                        borderRadius: 8,
                                                        fontSize: 11.5,
                                                        fontWeight: 600,
                                                        border: isSelected
                                                            ? "1px solid #2563EB"
                                                            : "1px solid #CBD5E1",
                                                        background: isSelected
                                                            ? "#EFF6FF"
                                                            : isDisabled
                                                              ? "#F8FAFC"
                                                              : "#FFFFFF",
                                                        color: isSelected
                                                            ? "#1D4ED8"
                                                            : isDisabled
                                                              ? "#94A3B8"
                                                              : "#334155",
                                                        cursor: isDisabled ? "not-allowed" : "pointer",
                                                    }}
                                                >
                                                    {isSelected ? "✓ " : "+ "}
                                                    {t.full_name}
                                                    {st ? ` (${st.status})` : ""}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}

                            {leadUnavail && (
                                <div style={{ padding: "10px 12px", borderRadius: 10, background: "#FFFBEB", border: "1px solid #FDE68A", fontSize: 12, display: "flex", flexDirection: "column", gap: 6 }}>
                                    <span style={{ fontWeight: 700, color: "#92400E" }}>
                                        {leadTechObj?.full_name} is marked {leadUnavail.status} on {selectedDate}. Select another technician/date or authorize override.
                                    </span>
                                    <label style={{ display: "flex", alignItems: "center", gap: 6, fontWeight: 600, color: "#78350F", cursor: "pointer" }}>
                                        <input
                                            type="checkbox"
                                            checked={scheduleOrderForm.override_unavailable}
                                            onChange={(e) =>
                                                setScheduleOrderForm((p) => ({ ...p, override_unavailable: e.target.checked }))
                                            }
                                        />
                                        Authorize override
                                    </label>
                                    {scheduleOrderForm.override_unavailable && (
                                        <input
                                            type="text"
                                            required
                                            value={scheduleOrderForm.override_reason}
                                            onChange={(e) =>
                                                setScheduleOrderForm((p) => ({ ...p, override_reason: e.target.value }))
                                            }
                                            placeholder="Brief override reason"
                                            className="input-field"
                                            style={{ fontSize: 12, background: "#FFFFFF" }}
                                        />
                                    )}
                                </div>
                            )}

                            <div>
                                <label className="section-label" style={{ display: "block", marginBottom: 4 }}>
                                    Notes (Optional)
                                </label>
                                <input
                                    type="text"
                                    value={scheduleOrderForm.notes}
                                    onChange={(e) =>
                                        setScheduleOrderForm((p) => ({ ...p, notes: e.target.value }))
                                    }
                                    placeholder="Delivery or installation note"
                                    className="input-field"
                                    style={{ fontSize: 12 }}
                                />
                            </div>

                            <div style={{ display: "flex", justifyContent: "flex-end", gap: 8, paddingTop: 6, borderTop: "1px solid #E2E8F0" }}>
                                <button
                                    type="button"
                                    className="btn-secondary"
                                    style={{ fontSize: 12, padding: "7px 14px" }}
                                    onClick={() => setScheduleOrderModal(null)}
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    className="btn-primary"
                                    disabled={schedulingOrder}
                                    style={{ fontSize: 12, padding: "7px 16px" }}
                                >
                                    {schedulingOrder ? "Scheduling..." : "Confirm Schedule"}
                                </button>
                            </div>
                        </form>
                    );
                })()}
            </Modal>

            {/* Reschedule Booking Modal */}
            <Modal
                open={Boolean(rescheduleModal)}
                onCancel={() => !rescheduling && setRescheduleModal(null)}
                onClose={() => !rescheduling && setRescheduleModal(null)}
                title={`Reschedule Booking #${rescheduleModal?.booking_id ?? ""}`}
                subtitle={
                    rescheduleModal
                        ? `${rescheduleModal.client_name} · ${rescheduleModal.service}`
                        : undefined
                }
                maxWidth={640}
            >
                {rescheduleModal && (() => {
                    const assignedIds = getBookingTechIds(rescheduleModal);
                    const dateVal = rescheduleForm.scheduled_date;
                    const conflictingTechs = assignedIds
                        .map((tid) => {
                            const tObj = technicians.find((t) => Number(t.user_id) === Number(tid));
                            const st = getTechUnavailableStatusOnDate(tObj, dateVal);
                            return st ? { name: tObj?.full_name || `Tech #${tid}`, status: st.status } : null;
                        })
                        .filter(Boolean);

                    return (
                        <form onSubmit={handleRescheduleSubmit} style={{ display: "flex", flexDirection: "column", gap: 14 }}>
                            <BookingCalendarPicker
                                compact
                                value={rescheduleForm.scheduled_date}
                                onChange={(ymd) =>
                                    setRescheduleForm((p) => ({ ...p, scheduled_date: ymd }))
                                }
                                scheduleConfig={scheduleConfig}
                                excludeBookingId={rescheduleModal.booking_id}
                                minDate={getTodayLocalYmd()}
                                onError={(msg) => addToast(msg, "error")}
                            />

                            <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 10 }}>
                                <div>
                                    <label className="section-label" style={{ display: "block", marginBottom: 4 }}>
                                        New Arrival Time
                                    </label>
                                    <select
                                        value={rescheduleForm.preferred_time}
                                        onChange={(e) =>
                                            setRescheduleForm((p) => ({ ...p, preferred_time: e.target.value }))
                                        }
                                        className="input-field"
                                        style={{ fontSize: 12 }}
                                    >
                                        {scheduleSlots.allSlots.map((slot) => (
                                            <option key={slot.id} value={slot.time}>
                                                {slot.label} ({slot.badge})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="section-label" style={{ display: "block", marginBottom: 4 }}>
                                        Reason (Optional)
                                    </label>
                                    <input
                                        type="text"
                                        value={rescheduleForm.reason}
                                        onChange={(e) =>
                                            setRescheduleForm((p) => ({ ...p, reason: e.target.value }))
                                        }
                                        placeholder="e.g. Customer request / tech schedule"
                                        className="input-field"
                                        style={{ fontSize: 12 }}
                                    />
                                </div>
                            </div>

                            {conflictingTechs.length > 0 && (
                                <div style={{ padding: "10px 12px", borderRadius: 10, background: "#FFFBEB", border: "1px solid #FDE68A", fontSize: 12, display: "flex", flexDirection: "column", gap: 6 }}>
                                    <span style={{ fontWeight: 700, color: "#92400E" }}>
                                        Assigned technician unavailable on {dateVal}: {conflictingTechs.map((x) => `${x.name} (${x.status})`).join(", ")}.
                                    </span>
                                    <label style={{ display: "flex", alignItems: "center", gap: 6, fontWeight: 600, color: "#78350F", cursor: "pointer" }}>
                                        <input
                                            type="checkbox"
                                            checked={rescheduleForm.override_unavailable}
                                            onChange={(e) =>
                                                setRescheduleForm((p) => ({ ...p, override_unavailable: e.target.checked }))
                                            }
                                        />
                                        Authorize override
                                    </label>
                                    {rescheduleForm.override_unavailable && (
                                        <input
                                            type="text"
                                            required
                                            value={rescheduleForm.override_reason}
                                            onChange={(e) =>
                                                setRescheduleForm((p) => ({ ...p, override_reason: e.target.value }))
                                            }
                                            placeholder="Brief override reason"
                                            className="input-field"
                                            style={{ fontSize: 12, background: "#FFFFFF" }}
                                        />
                                    )}
                                </div>
                            )}

                            <div style={{ display: "flex", justifyContent: "flex-end", gap: 8, paddingTop: 6, borderTop: "1px solid #E2E8F0" }}>
                                <button
                                    type="button"
                                    className="btn-secondary"
                                    style={{ fontSize: 12, padding: "7px 14px" }}
                                    onClick={() => setRescheduleModal(null)}
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    className="btn-primary"
                                    disabled={rescheduling}
                                    style={{ fontSize: 12, padding: "7px 16px" }}
                                >
                                    {rescheduling ? "Rescheduling..." : "Save New Schedule"}
                                </button>
                            </div>
                        </form>
                    );
                })()}
            </Modal>
        </div>
    );
}

export default Bookings;
