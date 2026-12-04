import { useCallback, useEffect, useId, useMemo, useRef, useState } from "react";
import {
    Briefcase,
    Building2,
    CheckCircle2,
    Clock,
    ExternalLink,
    FileText,
    Mail,
    MapPin,
    Phone,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldAlert,
    ShieldCheck,
    XCircle,
} from "lucide-react";
import StatusBadge from "../../Components/StatusBadge";
import {
    BUSINESS_MAX_DAILY_ATTEMPTS,
    BUSINESS_REGISTRATION_FIELDS,
    extractErrorMessage,
    formatStorageUrl,
    getBusinessFieldLabel,
    parseStructuredBusinessAddress,
} from "../../utils/superAdmin";

function getFieldDisplayValue(customer, fieldKey) {
    if (!customer) return "—";
    const addr =
        customer.structured_address || parseStructuredBusinessAddress(customer.address);

    switch (fieldKey) {
        case "company_name":
            return customer.company_name || "—";
        case "tin":
            return customer.tin || "—";
        case "given_name":
            return customer.given_name || "—";
        case "last_name":
            return customer.last_name || "—";
        case "representative_role":
            return customer.representative_role || "—";
        case "contact_number":
            return customer.contact_number || "—";
        case "email":
            return customer.email || "—";
        case "street_house":
            return addr.street_house || "—";
        case "barangay":
            return addr.barangay || "—";
        case "city":
            return addr.city || "—";
        case "province":
            return addr.province || "—";
        case "landmark":
            return addr.landmark || "None";
        case "business_permit":
            return customer.business_permit_url ? "Uploaded document" : "No file attached";
        default:
            return "—";
    }
}

export default function BusinessCustomerVerification({
    addToast,
    onDataChanged,
    endpoints,
}) {
    const captionId = useId();
    const validDialogTitleId = useId();
    const undoDialogTitleId = useId();
    const invalidDialogTitleId = useId();
    const validDialogRef = useRef(null);
    const undoDialogRef = useRef(null);
    const invalidDialogRef = useRef(null);

    const [customers, setCustomers] = useState([]);
    const [loading, setLoading] = useState(true);
    const [statusFilter, setStatusFilter] = useState("all");
    const [searchQuery, setSearchQuery] = useState("");
    const [submitting, setSubmitting] = useState(false);

    // Valid Confirmation Modal State
    const [validTarget, setValidTarget] = useState(null);

    // Undo Confirmation Modal State
    const [undoTarget, setUndoTarget] = useState(null);

    // Invalid Business Owner Modal State
    const [invalidTarget, setInvalidTarget] = useState(null);
    const [invalidFields, setInvalidFields] = useState([]);
    const [invalidReason, setInvalidReason] = useState("");
    const [invalidFormError, setInvalidFormError] = useState("");

    const fetchBusinessCustomers = useCallback(
        async (showLoader = true) => {
            if (!endpoints?.businessCustomers) return;
            if (showLoader) setLoading(true);
            try {
                const { data } = await window.axios.get(endpoints.businessCustomers);
                setCustomers(Array.isArray(data?.data) ? data.data : []);
            } catch (err) {
                addToast?.(
                    extractErrorMessage(err, "Unable to load business customer verifications."),
                    "error"
                );
            } finally {
                setLoading(false);
            }
        },
        [endpoints?.businessCustomers, addToast]
    );

    useEffect(() => {
        fetchBusinessCustomers(true);
    }, [fetchBusinessCustomers]);

    useEffect(() => {
        const dialog = validDialogRef.current;
        if (!dialog) return;
        if (validTarget && !dialog.open) {
            dialog.showModal();
        } else if (!validTarget && dialog.open) {
            dialog.close();
        }
    }, [validTarget]);

    useEffect(() => {
        const dialog = undoDialogRef.current;
        if (!dialog) return;
        if (undoTarget && !dialog.open) {
            dialog.showModal();
        } else if (!undoTarget && dialog.open) {
            dialog.close();
        }
    }, [undoTarget]);

    useEffect(() => {
        const dialog = invalidDialogRef.current;
        if (!dialog) return;
        if (invalidTarget && !dialog.open) {
            dialog.showModal();
        } else if (!invalidTarget && dialog.open) {
            dialog.close();
        }
    }, [invalidTarget]);

    const filteredCustomers = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return customers.filter((c) => {
            if (statusFilter !== "all" && c.verification_status !== statusFilter) {
                return false;
            }
            if (!q) return true;
            return [
                c.company_name,
                c.tin,
                c.full_name,
                c.representative_role,
                c.email,
                c.contact_number,
                c.address,
            ].some((val) => String(val || "").toLowerCase().includes(q));
        });
    }, [customers, statusFilter, searchQuery]);

    const counts = useMemo(
        () => ({
            all: customers.length,
            pending: customers.filter((c) => c.verification_status === "pending").length,
            approved: customers.filter((c) => c.verification_status === "approved").length,
            rejected: customers.filter((c) => c.verification_status === "rejected").length,
        }),
        [customers]
    );

    const openValidModal = (customer) => {
        setValidTarget(customer);
    };

    const closeValidModal = () => {
        if (submitting) return;
        setValidTarget(null);
    };

    const openInvalidModal = (customer) => {
        setInvalidTarget(customer);
        setInvalidFields(
            Array.isArray(customer?.verification_invalid_fields)
                ? customer.verification_invalid_fields
                : []
        );
        setInvalidReason(customer?.verification_rejection_reason || "");
        setInvalidFormError("");
    };

    const closeInvalidModal = () => {
        if (submitting) return;
        setInvalidTarget(null);
        setInvalidFields([]);
        setInvalidReason("");
        setInvalidFormError("");
    };

    const toggleInvalidField = (fieldKey) => {
        setInvalidFormError("");
        setInvalidFields((prev) =>
            prev.includes(fieldKey)
                ? prev.filter((k) => k !== fieldKey)
                : [...prev, fieldKey]
        );
    };

    const handleConfirmValid = async () => {
        if (!validTarget || !endpoints?.verifyBusinessCustomer || submitting) return;
        setSubmitting(true);
        try {
            const { data } = await window.axios.patch(
                endpoints.verifyBusinessCustomer(validTarget.user_id),
                {
                    verification_status: "approved",
                }
            );
            addToast?.(data?.message || "Business customer verified as valid.", "success");
            setValidTarget(null);
            await fetchBusinessCustomers(false);
            onDataChanged?.();
        } catch (err) {
            addToast?.(
                extractErrorMessage(err, "Unable to verify business customer."),
                "error"
            );
        } finally {
            setSubmitting(false);
        }
    };

    const handleConfirmUndo = async () => {
        if (!undoTarget || !endpoints?.verifyBusinessCustomer || submitting) return;
        setSubmitting(true);
        try {
            const { data } = await window.axios.patch(
                endpoints.verifyBusinessCustomer(undoTarget.user_id),
                {
                    verification_status: "pending",
                }
            );
            addToast?.(data?.message || "Verification reverted to pending.", "success");
            setUndoTarget(null);
            await fetchBusinessCustomers(false);
            onDataChanged?.();
        } catch (err) {
            addToast?.(
                extractErrorMessage(err, "Unable to undo verification."),
                "error"
            );
        } finally {
            setSubmitting(false);
        }
    };

    const handleConfirmInvalid = async (e) => {
        e.preventDefault();
        if (!invalidTarget || !endpoints?.verifyBusinessCustomer || submitting) return;

        if (invalidFields.length === 0) {
            setInvalidFormError("Select at least one invalid field.");
            return;
        }
        if (!invalidReason.trim()) {
            setInvalidFormError("Enter a reason for marking this customer invalid.");
            return;
        }

        setInvalidFormError("");
        setSubmitting(true);
        try {
            const { data } = await window.axios.patch(
                endpoints.verifyBusinessCustomer(invalidTarget.user_id),
                {
                    verification_status: "rejected",
                    rejection_reason: invalidReason.trim(),
                    invalid_fields: invalidFields,
                }
            );
            addToast?.(data?.message || "Business customer marked as invalid.", "success");
            setInvalidTarget(null);
            setInvalidFields([]);
            setInvalidReason("");
            await fetchBusinessCustomers(false);
            onDataChanged?.();
        } catch (err) {
            const msg = extractErrorMessage(err, "Unable to mark business customer invalid.");
            setInvalidFormError(msg);
            addToast?.(msg, "error");
        } finally {
            setSubmitting(false);
        }
    };

    const groupedFields = useMemo(() => {
        const groups = ["Company", "Representative", "Address"];
        return groups.map((group) => ({
            group,
            fields: BUSINESS_REGISTRATION_FIELDS.filter((f) => f.group === group),
        }));
    }, []);

    const summaryCards = [
        {
            id: "all",
            label: "Total Accounts",
            value: counts.all,
            Icon: Building2,
            iconBg: "bg-[#EAF2FF] text-[#2563EB] border-[#C7DDFD]",
            activeRing: "ring-2 ring-[#2563EB]/25 border-[#2563EB]",
        },
        {
            id: "pending",
            label: "Pending Review",
            value: counts.pending,
            Icon: Clock,
            iconBg: "bg-[#FFFBEB] text-[#D97706] border-[#FDE68A]",
            activeRing: "ring-2 ring-[#D97706]/25 border-[#D97706]",
        },
        {
            id: "approved",
            label: "Verified Valid",
            value: counts.approved,
            Icon: ShieldCheck,
            iconBg: "bg-[#F0FDF4] text-[#16A34A] border-[#BBF7D0]",
            activeRing: "ring-2 ring-[#16A34A]/25 border-[#16A34A]",
        },
        {
            id: "rejected",
            label: "Marked Invalid",
            value: counts.rejected,
            Icon: ShieldAlert,
            iconBg: "bg-[#FEF2F2] text-[#DC2626] border-[#FECACA]",
            activeRing: "ring-2 ring-[#DC2626]/25 border-[#DC2626]",
        },
    ];

    return (
        <div className="space-y-5">
            {/* Header */}
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 className="page-title font-display leading-tight">Business Customer</h1>
                    <p className="page-subtitle mt-0.5">
                        Verify company registrations, TIN records, and business permits
                    </p>
                </div>
                <button
                    type="button"
                    className="btn-secondary btn-sm self-start sm:self-auto inline-flex items-center gap-2"
                    onClick={() => fetchBusinessCustomers(true)}
                    disabled={loading}
                >
                    <RefreshCw className={`w-3.5 h-3.5 ${loading ? "animate-spin" : ""}`} />
                    <span>{loading ? "Refreshing..." : "Refresh"}</span>
                </button>
            </div>

            {/* Summary KPI Strip */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                {summaryCards.map((card) => {
                    const active = statusFilter === card.id;
                    const IconComp = card.Icon;
                    return (
                        <button
                            key={card.id}
                            type="button"
                            onClick={() => setStatusFilter(card.id)}
                            className={`text-left bg-white rounded-xl border p-4 transition cursor-pointer flex items-center justify-between gap-3 shadow-2xs hover:shadow-xs ${
                                active ? card.activeRing : "border-[#E2E8F0] hover:border-[#CBD5E1]"
                            }`}
                        >
                            <div className="min-w-0">
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-[#64748B] truncate">
                                    {card.label}
                                </p>
                                <p className="text-2xl font-bold text-[#10213F] mt-1 leading-none">
                                    {card.value}
                                </p>
                            </div>
                            <div
                                className={`w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 ${card.iconBg}`}
                            >
                                <IconComp className="w-5 h-5" />
                            </div>
                        </button>
                    );
                })}
            </div>

            {/* Directory Card with Integrated Toolbar + Table */}
            <div className="bg-white rounded-xl border border-[#E2E8F0] shadow-xs overflow-hidden">
                {/* Toolbar */}
                <div className="px-4 py-3.5 border-b border-[#E2E8F0] bg-[#F8FAFC]/80 flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div className="flex items-center gap-1.5 overflow-x-auto flex-nowrap">
                        {[
                            { id: "all", label: "All", count: counts.all },
                            { id: "pending", label: "Pending", count: counts.pending },
                            { id: "approved", label: "Valid", count: counts.approved },
                            { id: "rejected", label: "Invalid", count: counts.rejected },
                        ].map((tab) => {
                            const active = statusFilter === tab.id;
                            return (
                                <button
                                    key={tab.id}
                                    type="button"
                                    onClick={() => setStatusFilter(tab.id)}
                                    className={`px-3 py-1.5 rounded-lg text-xs whitespace-nowrap inline-flex items-center gap-1.5 border transition shrink-0 cursor-pointer ${
                                        active
                                            ? "bg-[#10213F] border-[#10213F] text-white font-semibold shadow-2xs"
                                            : "bg-white border-[#E2E8F0] text-[#475569] hover:border-[#CBD5E1] hover:text-[#10213F] font-medium"
                                    }`}
                                >
                                    <span>{tab.label}</span>
                                    <span
                                        className={`px-1.5 py-0.5 rounded-md text-[10px] font-bold ${
                                            active
                                                ? "bg-white/20 text-white"
                                                : "bg-[#F1F5F9] text-[#64748B]"
                                        }`}
                                    >
                                        {tab.count}
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    <div className="relative w-full md:w-72 shrink-0">
                        <Search className="w-3.5 h-3.5 text-[#94A3B8] absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            type="search"
                            aria-label="Search business customers"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Search company, TIN, name, email..."
                            className="input-field text-xs py-2 pl-9 pr-3 w-full bg-white"
                        />
                    </div>
                </div>

                {/* Responsive Table */}
                <div
                    tabIndex={0}
                    role="region"
                    aria-labelledby={captionId}
                    className="ct-table-region"
                >
                    <table className="w-full text-left min-w-[920px]">
                        <caption id={captionId} className="sr-only">
                            Business customer verification directory
                        </caption>
                        <thead>
                            <tr className="bg-[#F8FAFC] border-b border-[#E2E8F0]">
                                <th scope="col" className="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-[#64748B] bg-[#F8FAFC]">
                                    Company
                                </th>
                                <th scope="col" className="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-[#64748B] bg-[#F8FAFC]">
                                    TIN
                                </th>
                                <th scope="col" className="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-[#64748B] bg-[#F8FAFC]">
                                    Representative
                                </th>
                                <th scope="col" className="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-[#64748B] bg-[#F8FAFC]">
                                    Contact
                                </th>
                                <th scope="col" className="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-[#64748B] bg-[#F8FAFC]">
                                    Proof
                                </th>
                                <th scope="col" className="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-[#64748B] bg-[#F8FAFC]">
                                    Status
                                </th>
                                <th scope="col" className="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-[#64748B] text-right bg-[#F8FAFC]">
                                    Action
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {loading ? (
                                <tr>
                                    <td colSpan={7} className="p-10 text-center text-xs text-[#64748B]">
                                        <div className="inline-flex items-center gap-2">
                                            <RefreshCw className="w-4 h-4 animate-spin text-[#2563EB]" />
                                            <span>Loading business customers...</span>
                                        </div>
                                    </td>
                                </tr>
                            ) : filteredCustomers.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="p-10 text-center">
                                        <div className="inline-flex flex-col items-center gap-2 text-[#94A3B8]">
                                            <div className="w-10 h-10 rounded-full bg-[#F1F5F9] flex items-center justify-center">
                                                <Building2 className="w-5 h-5 text-[#94A3B8]" />
                                            </div>
                                            <p className="text-xs font-semibold text-[#64748B]">
                                                No business customer accounts found
                                            </p>
                                        </div>
                                    </td>
                                </tr>
                            ) : (
                                filteredCustomers.map((biz) => {
                                    const permitHref = formatStorageUrl(
                                        biz.business_permit_url || biz.business_permit_path
                                    );
                                    const invalidList = Array.isArray(biz.verification_invalid_fields)
                                        ? biz.verification_invalid_fields
                                        : [];

                                    return (
                                        <tr
                                            key={biz.user_id}
                                            className="border-t border-[#F1F5F9] hover:bg-[#F8FAFC] transition"
                                        >
                                            <th
                                                scope="row"
                                                className="px-4 py-3.5 font-normal text-left max-w-[260px]"
                                            >
                                                <div className="flex items-start gap-2.5">
                                                    <div className="w-8 h-8 rounded-lg bg-[#EAF2FF] border border-[#C7DDFD] text-[#2563EB] flex items-center justify-center shrink-0 mt-0.5">
                                                        <Building2 className="w-4 h-4" />
                                                    </div>
                                                    <div className="min-w-0">
                                                        <p className="text-[13px] font-bold text-[#10213F] leading-snug">
                                                            {biz.company_name || "Unnamed Company"}
                                                        </p>
                                                        <p className="text-[11px] text-[#64748B] mt-0.5 flex items-start gap-1 leading-snug">
                                                            <MapPin className="w-3 h-3 text-[#94A3B8] shrink-0 mt-0.5" />
                                                            <span className="line-clamp-2">{biz.address || "—"}</span>
                                                        </p>
                                                    </div>
                                                </div>
                                            </th>
                                            <td data-label="TIN" className="px-4 py-3.5 whitespace-nowrap">
                                                <span className="inline-flex items-center gap-1.5 font-mono text-xs font-semibold px-2.5 py-1 rounded-lg bg-[#F8FAFC] border border-[#E2E8F0] text-[#0F172A]">
                                                    {biz.tin || "N/A"}
                                                </span>
                                            </td>
                                            <td data-label="Representative" className="px-4 py-3.5">
                                                <p className="text-[13px] font-semibold text-[#1E293B]">
                                                    {biz.full_name || "—"}
                                                </p>
                                                <p className="text-[11px] text-[#2563EB] font-medium mt-0.5 inline-flex items-center gap-1">
                                                    <Briefcase className="w-3 h-3 shrink-0" />
                                                    <span>{biz.representative_role || "Representative"}</span>
                                                </p>
                                            </td>
                                            <td data-label="Contact" className="px-4 py-3.5 text-xs text-[#475569]">
                                                <p className="font-medium text-[#1E293B] inline-flex items-center gap-1.5">
                                                    <Mail className="w-3.5 h-3.5 text-[#94A3B8] shrink-0" />
                                                    <span>{biz.email || "—"}</span>
                                                </p>
                                                <p className="text-[11px] text-[#64748B] mt-1 flex items-center gap-1.5">
                                                    <Phone className="w-3 h-3 text-[#94A3B8] shrink-0" />
                                                    <span>{biz.contact_number || "—"}</span>
                                                </p>
                                            </td>
                                            <td data-label="Proof" className="px-4 py-3.5 text-xs whitespace-nowrap">
                                                {permitHref ? (
                                                    <a
                                                        href={permitHref}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#EAF2FF] border border-[#C7DDFD] text-[#1D4ED8] font-semibold text-xs hover:bg-[#DBEAFE] transition"
                                                    >
                                                        <FileText className="w-3.5 h-3.5 shrink-0" />
                                                        <span>View Proof</span>
                                                        <ExternalLink className="w-3 h-3 shrink-0" />
                                                    </a>
                                                ) : (
                                                    <span className="text-[11px] text-[#94A3B8]">No file</span>
                                                )}
                                            </td>
                                            <td data-label="Status" className="px-4 py-3.5">
                                                <div className="flex items-center gap-1.5 flex-wrap">
                                                    <StatusBadge
                                                        status={biz.verification_status_label || biz.verification_status}
                                                    />
                                                    {biz.resubmission_attempts > 0 && (
                                                        <span className="text-[10px] font-bold px-2 py-0.5 rounded-md bg-[#EEF2FF] text-[#4338CA] border border-[#C7D2FE]">
                                                            {biz.attempts_used_today ?? biz.resubmission_attempts}/{biz.max_daily_attempts ?? BUSINESS_MAX_DAILY_ATTEMPTS} Today
                                                        </span>
                                                    )}
                                                </div>
                                                {biz.verification_status === "rejected" && (
                                                    <div className="mt-1.5 space-y-1 max-w-[230px]">
                                                        {biz.verification_rejection_reason && (
                                                            <p className="text-[11px] text-[#DC2626] leading-snug">
                                                                {biz.verification_rejection_reason}
                                                            </p>
                                                        )}
                                                        {invalidList.length > 0 && (
                                                            <div className="flex flex-wrap gap-1">
                                                                {invalidList.map((fKey) => (
                                                                    <span
                                                                        key={fKey}
                                                                        className="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-[#FEF2F2] text-[#B91C1C] border border-[#FECACA]"
                                                                    >
                                                                        {getBusinessFieldLabel(fKey)}
                                                                    </span>
                                                                ))}
                                                            </div>
                                                        )}
                                                    </div>
                                                )}
                                            </td>
                                            <td data-label="Action" className="px-4 py-3.5 text-right whitespace-nowrap">
                                                <div className="inline-flex items-center gap-2 justify-end">
                                                    {biz.verification_status === "approved" ? (
                                                        <button
                                                            type="button"
                                                            disabled={submitting}
                                                            onClick={() => setUndoTarget(biz)}
                                                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white hover:bg-[#F8FAFC] border border-[#CBD5E1] text-[#334155] text-xs font-semibold shadow-2xs transition cursor-pointer disabled:opacity-50"
                                                        >
                                                            <RotateCcw className="w-3.5 h-3.5" />
                                                            <span>Undo</span>
                                                        </button>
                                                    ) : (
                                                        <>
                                                            <button
                                                                type="button"
                                                                disabled={submitting}
                                                                onClick={() => openValidModal(biz)}
                                                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#16A34A] hover:bg-[#15803D] text-white text-xs font-semibold shadow-2xs transition cursor-pointer disabled:opacity-50"
                                                            >
                                                                <CheckCircle2 className="w-3.5 h-3.5" />
                                                                <span>Valid</span>
                                                            </button>
                                                            {biz.verification_status !== "rejected" && (
                                                                <button
                                                                    type="button"
                                                                    disabled={submitting}
                                                                    onClick={() => openInvalidModal(biz)}
                                                                    className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#DC2626] hover:bg-[#B91C1C] text-white text-xs font-semibold shadow-2xs transition cursor-pointer disabled:opacity-50"
                                                                >
                                                                    <XCircle className="w-3.5 h-3.5" />
                                                                    <span>Invalid</span>
                                                                </button>
                                                            )}
                                                        </>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {/* Modal 1: Confirm Valid Business Customer */}
            <dialog
                ref={validDialogRef}
                aria-labelledby={validDialogTitleId}
                closedBy="closerequest"
                onCancel={(e) => {
                    if (submitting) {
                        e.preventDefault();
                        return;
                    }
                    closeValidModal();
                }}
                className="m-auto p-0 rounded-xl border border-[#E2E8F0] shadow-xl max-w-md w-[calc(100%-2rem)] bg-white"
            >
                {validTarget && (
                    <div className="p-6 space-y-4">
                        <div className="flex items-start gap-3">
                            <div className="w-10 h-10 rounded-xl bg-[#F0FDF4] border border-[#BBF7D0] text-[#16A34A] flex items-center justify-center shrink-0">
                                <ShieldCheck className="w-5 h-5" />
                            </div>
                            <div>
                                <h2 id={validDialogTitleId} className="text-base font-bold text-[#10213F]">
                                    Verify Business Customer
                                </h2>
                                <p className="text-xs text-[#64748B] mt-0.5">
                                    Confirm this account as valid to unlock booking access.
                                </p>
                            </div>
                        </div>

                        <div className="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3.5 text-xs space-y-1.5">
                            <p className="text-[#10213F] font-bold text-sm">
                                {validTarget.company_name || "Unnamed Company"}
                            </p>
                            <p className="text-[#334155]">
                                <span className="text-[#64748B]">TIN:</span>{" "}
                                <span className="font-mono font-semibold text-[#0F172A]">
                                    {validTarget.tin || "N/A"}
                                </span>
                            </p>
                            <p className="text-[#334155]">
                                <span className="text-[#64748B]">Representative:</span>{" "}
                                <strong>{validTarget.full_name}</strong> ({validTarget.representative_role || "Representative"})
                            </p>
                            <p className="text-[#334155]">
                                <span className="text-[#64748B]">Email:</span> {validTarget.email}
                            </p>
                        </div>

                        <div className="flex justify-end gap-2 pt-2 border-t border-[#F1F5F9]">
                            <button
                                type="button"
                                autoFocus
                                disabled={submitting}
                                onClick={closeValidModal}
                                className="btn-secondary btn-sm"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                disabled={submitting}
                                onClick={handleConfirmValid}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#16A34A] hover:bg-[#15803D] text-white text-xs font-bold transition cursor-pointer disabled:opacity-50"
                            >
                                <CheckCircle2 className="w-3.5 h-3.5" />
                                <span>{submitting ? "Confirming..." : "Confirm"}</span>
                            </button>
                        </div>
                    </div>
                )}
            </dialog>

            {/* Modal 1b: Confirm Undo Verification */}
            <dialog
                ref={undoDialogRef}
                aria-labelledby={undoDialogTitleId}
                closedBy="closerequest"
                onCancel={(e) => {
                    if (submitting) {
                        e.preventDefault();
                        return;
                    }
                    setUndoTarget(null);
                }}
                className="m-auto p-0 rounded-xl border border-[#E2E8F0] shadow-xl max-w-md w-[calc(100%-2rem)] bg-white"
            >
                {undoTarget && (
                    <div className="p-6 space-y-4">
                        <div className="flex items-start gap-3">
                            <div className="w-10 h-10 rounded-xl bg-[#FFFBEB] border border-[#FDE68A] text-[#D97706] flex items-center justify-center shrink-0">
                                <RotateCcw className="w-5 h-5" />
                            </div>
                            <div>
                                <h2 id={undoDialogTitleId} className="text-base font-bold text-[#10213F]">
                                    Undo Verification
                                </h2>
                                <p className="text-xs text-[#64748B] mt-0.5">
                                    Revert <strong>{undoTarget.company_name || "this business"}</strong> back to Pending status?
                                </p>
                            </div>
                        </div>

                        <div className="flex justify-end gap-2 pt-2 border-t border-[#F1F5F9]">
                            <button
                                type="button"
                                autoFocus
                                disabled={submitting}
                                onClick={() => setUndoTarget(null)}
                                className="btn-secondary btn-sm"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                disabled={submitting}
                                onClick={handleConfirmUndo}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#D97706] hover:bg-[#B45309] text-white text-xs font-bold transition cursor-pointer disabled:opacity-50"
                            >
                                <RotateCcw className="w-3.5 h-3.5" />
                                <span>{submitting ? "Reverting..." : "Confirm"}</span>
                            </button>
                        </div>
                    </div>
                )}
            </dialog>

            {/* Modal 2: Invalid Business Owner (Reason + Invalid Fields) */}
            <dialog
                ref={invalidDialogRef}
                aria-labelledby={invalidDialogTitleId}
                closedBy="none"
                onCancel={(e) => {
                    e.preventDefault();
                    if (!submitting) closeInvalidModal();
                }}
                className="m-auto p-0 rounded-xl border border-[#E2E8F0] shadow-xl max-w-2xl w-[calc(100%-2rem)] bg-white"
            >
                {invalidTarget && (
                    <form onSubmit={handleConfirmInvalid} className="p-6 space-y-4">
                        <div className="flex items-start justify-between gap-3">
                            <div className="flex items-start gap-3">
                                <div className="w-10 h-10 rounded-xl bg-[#FEF2F2] border border-[#FECACA] text-[#DC2626] flex items-center justify-center shrink-0">
                                    <ShieldAlert className="w-5 h-5" />
                                </div>
                                <div>
                                    <h2 id={invalidDialogTitleId} className="text-base font-bold text-[#10213F]">
                                        Mark Business Customer Invalid
                                    </h2>
                                    <p className="text-xs text-[#64748B] mt-0.5">
                                        {invalidTarget.company_name || "Unnamed Company"} ·{" "}
                                        <span className="font-mono">{invalidTarget.tin || "No TIN"}</span>
                                    </p>
                                </div>
                            </div>
                            <span className="text-[11px] font-semibold px-2.5 py-1 rounded-lg bg-[#FEF2F2] text-[#DC2626] border border-[#FECACA] shrink-0">
                                {invalidFields.length} selected
                            </span>
                        </div>

                        {invalidFormError && (
                            <div
                                role="alert"
                                className="p-2.5 rounded-lg bg-[#FEF2F2] border border-[#FECACA] text-[#991B1B] text-xs font-semibold"
                            >
                                {invalidFormError}
                            </div>
                        )}

                        <div className="space-y-3 max-h-[42vh] overflow-y-auto pr-1">
                            <p className="text-xs font-bold text-[#1E293B]">
                                Select Invalid Field(s) <span className="text-[#DC2626]">*</span>
                            </p>
                            {groupedFields.map(({ group, fields }) => (
                                <div key={group} className="space-y-1.5">
                                    <span className="text-[10px] font-bold uppercase tracking-wider text-[#64748B] block">
                                        {group}
                                    </span>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        {fields.map((field) => {
                                            const checked = invalidFields.includes(field.key);
                                            const val = getFieldDisplayValue(invalidTarget, field.key);
                                            return (
                                                <label
                                                    key={field.key}
                                                    className={`flex items-start gap-2.5 p-2.5 rounded-lg border text-xs cursor-pointer transition ${
                                                        checked
                                                            ? "bg-[#FEF2F2] border-[#FCA5A5]"
                                                            : "bg-[#F8FAFC] border-[#E2E8F0] hover:border-[#CBD5E1]"
                                                    }`}
                                                >
                                                    <input
                                                        type="checkbox"
                                                        checked={checked}
                                                        disabled={submitting}
                                                        onChange={() => toggleInvalidField(field.key)}
                                                        className="mt-0.5 rounded border-gray-300 text-[#DC2626] focus:ring-[#DC2626]"
                                                    />
                                                    <div className="min-w-0 flex-1">
                                                        <span className="font-semibold text-[#1E293B] block">
                                                            {field.label}
                                                        </span>
                                                        <span className="text-[11px] text-[#64748B] block truncate" title={val}>
                                                            {val}
                                                        </span>
                                                    </div>
                                                </label>
                                            );
                                        })}
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div>
                            <label
                                htmlFor="invalid-business-reason"
                                className="block text-xs font-bold text-[#1E293B] mb-1.5"
                            >
                                Reason <span className="text-[#DC2626]">*</span>
                            </label>
                            <textarea
                                id="invalid-business-reason"
                                rows={3}
                                disabled={submitting}
                                value={invalidReason}
                                onChange={(e) => {
                                    setInvalidFormError("");
                                    setInvalidReason(e.target.value);
                                }}
                                placeholder="Explain why the selected registration detail(s) are invalid..."
                                className="input-field text-xs w-full"
                            />
                        </div>

                        <div className="flex justify-end gap-2 pt-3 border-t border-[#F1F5F9]">
                            <button
                                type="button"
                                autoFocus
                                disabled={submitting}
                                onClick={closeInvalidModal}
                                className="btn-secondary btn-sm"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={submitting}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#DC2626] hover:bg-[#B91C1C] text-white text-xs font-bold transition cursor-pointer disabled:opacity-50"
                            >
                                <XCircle className="w-3.5 h-3.5" />
                                <span>{submitting ? "Saving..." : "Confirm"}</span>
                            </button>
                        </div>
                    </form>
                )}
            </dialog>
        </div>
    );
}
