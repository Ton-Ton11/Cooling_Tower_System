import React, { useCallback, useEffect, useMemo, useRef, useState } from "react";
import {
    Building2,
    Calendar,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ChevronUp,
    Clock,
    Mail,
    MapPin,
    Phone,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldCheck,
    User,
    Users,
    Wind,
    Wrench,
    X,
} from "lucide-react";
import StatusBadge from "../../Components/StatusBadge";
import WarrantyTiersDisplay, {
    WarrantyStatusPill,
} from "../../Components/WarrantyTiersDisplay";
import {
    SUPER_ADMIN_ENDPOINTS,
    extractErrorMessage,
    formatCurrency,
} from "../../utils/superAdmin";

const PMS_BADGE_STYLES = {
    Overdue: { bg: "#FEF2F2", text: "#B91C1C", border: "#FECACA" },
    "Due Soon": { bg: "#FFFBEB", text: "#B45309", border: "#FDE68A" },
    Upcoming: { bg: "#EFF6FF", text: "#1D4ED8", border: "#BFDBFE" },
    "No Forecast": { bg: "#F1F5F9", text: "#64748B", border: "#E2E8F0" },
};

function PmsBadge({ label }) {
    const st = PMS_BADGE_STYLES[label] || PMS_BADGE_STYLES["No Forecast"];
    return (
        <span
            style={{
                display: "inline-flex",
                alignItems: "center",
                padding: "2px 8px",
                borderRadius: 999,
                fontSize: 10,
                fontWeight: 700,
                background: st.bg,
                color: st.text,
                border: `1px solid ${st.border}`,
                whiteSpace: "nowrap",
            }}
        >
            {label}
        </span>
    );
}

export default function MyCustomers({
    endpoints = SUPER_ADMIN_ENDPOINTS,
    addToast,
}) {
    const [customers, setCustomers] = useState([]);
    const [meta, setMeta] = useState({
        current_page: 1,
        last_page: 1,
        per_page: 15,
        total: 0,
        from: null,
        to: null,
    });
    const [filterOptions, setFilterOptions] = useState({
        brands: [],
        unit_types: [],
    });
    const [canFilterMyServiced, setCanFilterMyServiced] = useState(false);

    // Filter state
    const [searchInput, setSearchInput] = useState("");
    const [search, setSearch] = useState("");
    const [customerType, setCustomerType] = useState("all");
    const [warrantyStatus, setWarrantyStatus] = useState("all");
    const [brand, setBrand] = useState("");
    const [unitType, setUnitType] = useState("");
    const [pmsStatus, setPmsStatus] = useState("all");
    const [scope, setScope] = useState("all");
    const [page, setPage] = useState(1);

    const [loading, setLoading] = useState(true);
    const [refreshing, setRefreshing] = useState(false);

    // Detail drawer state
    const [selectedCustomerId, setSelectedCustomerId] = useState(null);
    const [detailData, setDetailData] = useState(null);
    const [detailLoading, setDetailLoading] = useState(false);
    const [detailTab, setDetailTab] = useState("details");
    const [expandedUnitKey, setExpandedUnitKey] = useState(null);
    const [expandedBookingId, setExpandedBookingId] = useState(null);

    const debounceRef = useRef(null);

    useEffect(() => {
        clearTimeout(debounceRef.current);
        debounceRef.current = setTimeout(() => {
            setSearch(searchInput.trim());
            setPage(1);
        }, 260);
        return () => clearTimeout(debounceRef.current);
    }, [searchInput]);

    const hasActiveFilters = useMemo(
        () =>
            Boolean(
                search ||
                    customerType !== "all" ||
                    warrantyStatus !== "all" ||
                    brand ||
                    unitType ||
                    pmsStatus !== "all" ||
                    scope !== "all"
            ),
        [search, customerType, warrantyStatus, brand, unitType, pmsStatus, scope]
    );

    const resetFilters = () => {
        setSearchInput("");
        setSearch("");
        setCustomerType("all");
        setWarrantyStatus("all");
        setBrand("");
        setUnitType("");
        setPmsStatus("all");
        setScope("all");
        setPage(1);
    };

    const fetchCustomers = useCallback(
        async (isSilent = false) => {
            if (!endpoints?.myCustomers) return;
            if (isSilent) setRefreshing(true);
            else setLoading(true);
            try {
                const res = await window.axios.get(endpoints.myCustomers, {
                    params: {
                        search: search || undefined,
                        customer_type: customerType,
                        warranty_status: warrantyStatus,
                        brand: brand || undefined,
                        unit_type: unitType || undefined,
                        pms_status: pmsStatus,
                        scope,
                        page,
                        per_page: 15,
                    },
                });
                setCustomers(Array.isArray(res.data?.data) ? res.data.data : []);
                if (res.data?.meta) setMeta(res.data.meta);
                if (res.data?.filter_options)
                    setFilterOptions(res.data.filter_options);
                setCanFilterMyServiced(Boolean(res.data?.can_filter_my_serviced));
            } catch (error) {
                addToast?.(
                    extractErrorMessage(error, "Unable to load customers."),
                    "error"
                );
            } finally {
                setLoading(false);
                setRefreshing(false);
            }
        },
        [
            endpoints?.myCustomers,
            search,
            customerType,
            warrantyStatus,
            brand,
            unitType,
            pmsStatus,
            scope,
            page,
            addToast,
        ]
    );

    useEffect(() => {
        fetchCustomers(false);
    }, [fetchCustomers]);

    const openCustomerDetail = useCallback(
        async (customerId) => {
            if (!endpoints?.myCustomerDetail) return;
            setSelectedCustomerId(customerId);
            setDetailTab("details");
            setExpandedUnitKey(null);
            setExpandedBookingId(null);
            setDetailLoading(true);
            try {
                const res = await window.axios.get(
                    endpoints.myCustomerDetail(customerId)
                );
                setDetailData(res.data || null);
                if (Array.isArray(res.data?.units) && res.data.units.length > 0) {
                    setExpandedUnitKey(res.data.units[0].unit_key);
                }
            } catch (error) {
                addToast?.(
                    extractErrorMessage(
                        error,
                        "Unable to load customer profile."
                    ),
                    "error"
                );
                setSelectedCustomerId(null);
            } finally {
                setDetailLoading(false);
            }
        },
        [endpoints, addToast]
    );

    const closeDrawer = () => {
        setSelectedCustomerId(null);
        setDetailData(null);
    };

    const thStyle = {
        padding: "11px 14px",
        textAlign: "left",
        fontSize: 11,
        fontWeight: 700,
        color: "#64748B",
        textTransform: "uppercase",
        letterSpacing: "0.04em",
        borderBottom: "1px solid #E2E8F0",
        background: "#F8FAFC",
        whiteSpace: "nowrap",
    };

    const tdStyle = {
        padding: "12px 14px",
        fontSize: 13,
        color: "#0F172A",
        borderBottom: "1px solid #F1F5F9",
        verticalAlign: "middle",
    };

    return (
        <div className="flex flex-col gap-4">
            {/* Compact Header */}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-2.5">
                    <div
                        className="w-9 h-9 rounded-xl flex items-center justify-center text-white shrink-0"
                        style={{ background: "#10213F" }}
                    >
                        <Users size={18} />
                    </div>
                    <div>
                        <h1 className="text-lg font-extrabold text-[#10213F] leading-tight m-0">
                            My Customers
                        </h1>
                        <p className="text-xs text-slate-500 m-0">
                            {meta.total} {meta.total === 1 ? "customer" : "customers"}
                        </p>
                    </div>
                </div>

                <div className="flex items-center gap-2 flex-wrap">
                    {canFilterMyServiced && (
                        <div className="inline-flex rounded-lg border border-slate-200 bg-white p-0.5">
                            {[
                                { id: "all", label: "All Customers" },
                                { id: "my_serviced", label: "My Serviced" },
                            ].map((opt) => (
                                <button
                                    key={opt.id}
                                    type="button"
                                    onClick={() => {
                                        setScope(opt.id);
                                        setPage(1);
                                    }}
                                    className={`px-3 py-1.5 rounded-md text-xs font-bold transition-colors cursor-pointer ${
                                        scope === opt.id
                                            ? "bg-[#2563EB] text-white"
                                            : "text-slate-600 hover:bg-slate-50"
                                    }`}
                                >
                                    {opt.label}
                                </button>
                            ))}
                        </div>
                    )}

                    <button
                        type="button"
                        onClick={() => fetchCustomers(true)}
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

            {/* Compact Filter Toolbar */}
            <div className="bg-white rounded-xl border border-slate-200 p-3 flex flex-col gap-2.5 shadow-xs">
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2">
                    {/* Search */}
                    <div className="relative sm:col-span-2">
                        <Search
                            size={14}
                            className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"
                        />
                        <input
                            type="text"
                            value={searchInput}
                            onChange={(e) => setSearchInput(e.target.value)}
                            placeholder="Search name, phone, address, brand, serial..."
                            className="w-full pl-8 pr-3 py-2 text-xs rounded-lg border border-slate-200 bg-slate-50/70 focus:bg-white focus:border-[#2563EB] focus:outline-none text-slate-800"
                        />
                    </div>

                    {/* Customer Type */}
                    <select
                        aria-label="Customer Type"
                        value={customerType}
                        onChange={(e) => {
                            setCustomerType(e.target.value);
                            setPage(1);
                        }}
                        className="px-2.5 py-2 text-xs font-medium rounded-lg border border-slate-200 bg-white text-slate-700 focus:border-[#2563EB] focus:outline-none"
                    >
                        <option value="all">Type: All</option>
                        <option value="residential">Residential</option>
                        <option value="business">Business</option>
                    </select>

                    {/* Warranty Status */}
                    <select
                        aria-label="Warranty Status"
                        value={warrantyStatus}
                        onChange={(e) => {
                            setWarrantyStatus(e.target.value);
                            setPage(1);
                        }}
                        className="px-2.5 py-2 text-xs font-medium rounded-lg border border-slate-200 bg-white text-slate-700 focus:border-[#2563EB] focus:outline-none"
                    >
                        <option value="all">Warranty: All</option>
                        <option value="active">Active</option>
                        <option value="expiring_soon">Expiring Soon</option>
                        <option value="expired">Expired</option>
                        <option value="none">None</option>
                    </select>

                    {/* Brand */}
                    <select
                        aria-label="Brand"
                        value={brand}
                        onChange={(e) => {
                            setBrand(e.target.value);
                            setPage(1);
                        }}
                        className="px-2.5 py-2 text-xs font-medium rounded-lg border border-slate-200 bg-white text-slate-700 focus:border-[#2563EB] focus:outline-none"
                    >
                        <option value="">Brand: All</option>
                        {(filterOptions.brands || []).map((b) => (
                            <option key={b} value={b}>
                                {b}
                            </option>
                        ))}
                    </select>

                    {/* Unit Type */}
                    <select
                        aria-label="Unit Type"
                        value={unitType}
                        onChange={(e) => {
                            setUnitType(e.target.value);
                            setPage(1);
                        }}
                        className="px-2.5 py-2 text-xs font-medium rounded-lg border border-slate-200 bg-white text-slate-700 focus:border-[#2563EB] focus:outline-none"
                    >
                        <option value="">Unit Type: All</option>
                        {(filterOptions.unit_types || []).map((ut) => (
                            <option key={ut} value={ut}>
                                {ut}
                            </option>
                        ))}
                    </select>
                </div>

                {/* Secondary compact row: PMS Pills + Conditional Reset */}
                <div className="flex flex-wrap items-center justify-between gap-2 pt-1 border-t border-slate-100">
                    <div className="flex items-center gap-1.5 flex-wrap">
                        <span className="text-[11px] font-bold uppercase tracking-wider text-slate-400 mr-1">
                            PMS
                        </span>
                        {[
                            { id: "all", label: "All" },
                            { id: "upcoming", label: "Upcoming" },
                            { id: "overdue", label: "Overdue" },
                            { id: "no_forecast", label: "No Forecast" },
                        ].map((opt) => (
                            <button
                                key={opt.id}
                                type="button"
                                onClick={() => {
                                    setPmsStatus(opt.id);
                                    setPage(1);
                                }}
                                className={`px-2.5 py-1 rounded-full text-[11px] font-bold border transition-colors cursor-pointer ${
                                    pmsStatus === opt.id
                                        ? "bg-[#10213F] text-white border-[#10213F]"
                                        : "bg-white text-slate-600 border-slate-200 hover:bg-slate-50"
                                }`}
                            >
                                {opt.label}
                            </button>
                        ))}
                    </div>

                    {hasActiveFilters && (
                        <button
                            type="button"
                            onClick={resetFilters}
                            className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold text-rose-600 bg-rose-50 border border-rose-200 hover:bg-rose-100 cursor-pointer"
                        >
                            <RotateCcw size={11} /> Reset
                        </button>
                    )}
                </div>
            </div>

            {/* Masterlist Table */}
            <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full border-collapse min-w-[760px]">
                        <thead>
                            <tr>
                                <th style={thStyle}>Customer</th>
                                <th style={thStyle}>Location</th>
                                <th style={thStyle}>AC Units</th>
                                <th style={thStyle}>Warranty</th>
                                <th style={thStyle}>Last Service / Next PMS</th>
                                <th style={{ ...thStyle, textAlign: "right" }}>
                                    Action
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {loading ? (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="py-12 text-center text-xs text-slate-500"
                                    >
                                        Loading customers...
                                    </td>
                                </tr>
                            ) : customers.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="py-12 text-center text-xs text-slate-500"
                                    >
                                        No customers found.
                                    </td>
                                </tr>
                            ) : (
                                customers.map((c) => (
                                    <tr
                                        key={c.user_id}
                                        onClick={() =>
                                            openCustomerDetail(c.user_id)
                                        }
                                        className="hover:bg-slate-50/80 transition-colors cursor-pointer"
                                    >
                                        <td style={tdStyle}>
                                            <div className="flex flex-col gap-0.5">
                                                <div className="flex items-center gap-1.5 flex-wrap">
                                                    <span className="font-bold text-slate-900 text-sm">
                                                        {c.account_type ===
                                                            "business" &&
                                                        c.company_name
                                                            ? c.company_name
                                                            : c.name}
                                                    </span>
                                                    <span
                                                        className={`text-[10px] font-bold px-2 py-0.5 rounded-full border ${
                                                            c.account_type ===
                                                            "business"
                                                                ? "bg-indigo-50 text-indigo-700 border-indigo-200"
                                                                : "bg-slate-100 text-slate-600 border-slate-200"
                                                        }`}
                                                    >
                                                        {c.customer_type_label}
                                                    </span>
                                                </div>
                                                <span className="text-xs text-slate-500">
                                                    {c.account_type ===
                                                        "business" &&
                                                    c.company_name
                                                        ? `${c.name} · `
                                                        : ""}
                                                    {c.contact_number ||
                                                        c.email ||
                                                        "—"}
                                                </span>
                                            </div>
                                        </td>

                                        <td style={tdStyle}>
                                            <span className="text-xs text-slate-600 inline-flex items-center gap-1">
                                                <MapPin
                                                    size={12}
                                                    className="text-slate-400 shrink-0"
                                                />
                                                <span className="truncate max-w-[180px]">
                                                    {c.location_short || "—"}
                                                </span>
                                            </span>
                                        </td>

                                        <td style={tdStyle}>
                                            {c.unit_count > 0 ? (
                                                <div className="flex flex-col gap-0.5">
                                                    <span className="text-xs font-bold text-slate-800">
                                                        {c.unit_count}{" "}
                                                        {c.unit_count === 1
                                                            ? "Unit"
                                                            : "Units"}
                                                    </span>
                                                    {c.primary_unit_preview && (
                                                        <span className="text-[11px] text-slate-500 truncate max-w-[170px]">
                                                            {
                                                                c.primary_unit_preview
                                                            }
                                                        </span>
                                                    )}
                                                </div>
                                            ) : (
                                                <span className="text-xs text-slate-400">
                                                    —
                                                </span>
                                            )}
                                        </td>

                                        <td style={tdStyle}>
                                            <WarrantyStatusPill
                                                status={c.warranty_status}
                                                size="xs"
                                            />
                                        </td>

                                        <td style={tdStyle}>
                                            <div className="flex flex-col gap-1">
                                                <span className="text-xs text-slate-600">
                                                    {c.last_service_formatted
                                                        ? `Last: ${c.last_service_formatted}`
                                                        : "No service yet"}
                                                </span>
                                                <div className="flex items-center gap-1.5">
                                                    {c.next_pms_formatted ? (
                                                        <>
                                                            <span className="text-xs font-bold text-slate-900">
                                                                Next:{" "}
                                                                {
                                                                    c.next_pms_formatted
                                                                }
                                                            </span>
                                                            <PmsBadge
                                                                label={
                                                                    c.pms_urgency
                                                                }
                                                            />
                                                        </>
                                                    ) : (
                                                        <PmsBadge label="No Forecast" />
                                                    )}
                                                </div>
                                            </div>
                                        </td>

                                        <td
                                            style={{
                                                ...tdStyle,
                                                textAlign: "right",
                                            }}
                                            onClick={(e) => e.stopPropagation()}
                                        >
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    openCustomerDetail(
                                                        c.user_id
                                                    )
                                                }
                                                className="px-3 py-1.5 rounded-lg text-xs font-bold text-[#2563EB] bg-blue-50 border border-blue-200 hover:bg-blue-100 cursor-pointer"
                                            >
                                                View
                                            </button>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Pagination Bar */}
                {meta.total > 0 && (
                    <div className="px-4 py-3 border-t border-slate-100 bg-slate-50/50 flex flex-wrap items-center justify-between gap-2">
                        <span className="text-xs text-slate-500">
                            Showing {meta.from}–{meta.to} of {meta.total}
                        </span>
                        <div className="flex items-center gap-1.5">
                            <button
                                type="button"
                                disabled={meta.current_page <= 1}
                                onClick={() =>
                                    setPage((p) => Math.max(1, p - 1))
                                }
                                className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 disabled:opacity-40 cursor-pointer"
                            >
                                <ChevronLeft size={13} /> Prev
                            </button>
                            <span className="text-xs font-bold text-slate-700 px-2">
                                {meta.current_page} / {meta.last_page}
                            </span>
                            <button
                                type="button"
                                disabled={meta.current_page >= meta.last_page}
                                onClick={() =>
                                    setPage((p) =>
                                        Math.min(meta.last_page, p + 1)
                                    )
                                }
                                className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 disabled:opacity-40 cursor-pointer"
                            >
                                Next <ChevronRight size={13} />
                            </button>
                        </div>
                    </div>
                )}
            </div>

            {/* Customer Detail Slide-Over Drawer */}
            {selectedCustomerId !== null && (
                <div
                    className="fixed inset-0 z-50 flex justify-end bg-slate-900/40 backdrop-blur-[1px]"
                    onClick={closeDrawer}
                >
                    <div
                        className="w-full max-w-[640px] h-full bg-white shadow-2xl flex flex-col overflow-hidden"
                        onClick={(e) => e.stopPropagation()}
                    >
                        {/* Drawer Header */}
                        <div
                            className="px-5 py-4 flex items-center justify-between gap-3 border-b border-slate-200 shrink-0"
                            style={{ background: "#10213F", color: "#FFFFFF" }}
                        >
                            <div className="min-w-0">
                                <div className="flex items-center gap-2 flex-wrap">
                                    <h2 className="text-base font-extrabold truncate m-0">
                                        {detailData?.profile?.account_type ===
                                            "business" &&
                                        detailData?.profile?.company_name
                                            ? detailData.profile.company_name
                                            : detailData?.profile?.name ||
                                              "Customer"}
                                    </h2>
                                    {detailData?.profile && (
                                        <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-white/15 text-white">
                                            {
                                                detailData.profile
                                                    .customer_type_label
                                            }
                                        </span>
                                    )}
                                </div>
                                {detailData?.profile?.contact_number && (
                                    <p className="text-xs text-blue-200 m-0 mt-0.5">
                                        {detailData.profile.contact_number}
                                        {detailData.profile.email
                                            ? ` · ${detailData.profile.email}`
                                            : ""}
                                    </p>
                                )}
                            </div>
                            <button
                                type="button"
                                onClick={closeDrawer}
                                className="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center text-white cursor-pointer shrink-0"
                            >
                                <X size={16} />
                            </button>
                        </div>

                        {/* 3 Clean Sub-Tabs */}
                        <div className="px-5 pt-3 border-b border-slate-200 bg-slate-50/70 flex items-center gap-2 shrink-0 overflow-x-auto">
                            {[
                                { id: "details", label: "Details" },
                                {
                                    id: "units",
                                    label: `AC Units & Warranty (${
                                        detailData?.units?.length ?? 0
                                    })`,
                                },
                                {
                                    id: "history",
                                    label: `Service History (${
                                        detailData?.service_history?.length ?? 0
                                    })`,
                                },
                            ].map((t) => (
                                <button
                                    key={t.id}
                                    type="button"
                                    onClick={() => setDetailTab(t.id)}
                                    className={`px-3.5 py-2 text-xs font-bold border-b-2 transition-colors whitespace-nowrap cursor-pointer ${
                                        detailTab === t.id
                                            ? "border-[#2563EB] text-[#2563EB]"
                                            : "border-transparent text-slate-500 hover:text-slate-800"
                                    }`}
                                >
                                    {t.label}
                                </button>
                            ))}
                        </div>

                        {/* Drawer Body */}
                        <div className="flex-1 overflow-y-auto p-5 bg-[#F8FAFC]">
                            {detailLoading ? (
                                <div className="py-12 text-center text-xs text-slate-500">
                                    Loading details...
                                </div>
                            ) : !detailData ? (
                                <div className="py-12 text-center text-xs text-slate-500">
                                    No data available.
                                </div>
                            ) : detailTab === "details" ? (
                                <div className="flex flex-col gap-3">
                                    <div className="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                        <div>
                                            <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                Full Name
                                            </span>
                                            <span className="text-sm font-bold text-slate-900">
                                                {detailData.profile.name}
                                            </span>
                                        </div>
                                        <div>
                                            <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                Account Type
                                            </span>
                                            <span className="text-sm font-bold text-slate-900">
                                                {
                                                    detailData.profile
                                                        .customer_type_label
                                                }
                                            </span>
                                        </div>

                                        {detailData.profile.account_type ===
                                            "business" && (
                                            <>
                                                <div>
                                                    <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                        Company
                                                    </span>
                                                    <span className="text-sm font-bold text-slate-900 inline-flex items-center gap-1.5">
                                                        <Building2
                                                            size={13}
                                                            className="text-indigo-600"
                                                        />
                                                        {detailData.profile
                                                            .company_name ||
                                                            "—"}
                                                    </span>
                                                </div>
                                                <div>
                                                    <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                        Verification
                                                    </span>
                                                    <div className="mt-0.5">
                                                        <StatusBadge
                                                            status={
                                                                detailData
                                                                    .profile
                                                                    .verification_status ||
                                                                "Pending"
                                                            }
                                                        />
                                                    </div>
                                                </div>
                                                {detailData.profile.tin && (
                                                    <div>
                                                        <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                            TIN
                                                        </span>
                                                        <span className="text-xs font-mono font-semibold text-slate-800">
                                                            {
                                                                detailData
                                                                    .profile.tin
                                                            }
                                                        </span>
                                                    </div>
                                                )}
                                                {detailData.profile
                                                    .representative_role && (
                                                    <div>
                                                        <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                            Representative Role
                                                        </span>
                                                        <span className="text-xs font-semibold text-slate-800">
                                                            {
                                                                detailData
                                                                    .profile
                                                                    .representative_role
                                                            }
                                                        </span>
                                                    </div>
                                                )}
                                            </>
                                        )}

                                        <div>
                                            <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                Email
                                            </span>
                                            <span className="text-xs font-semibold text-slate-800 inline-flex items-center gap-1.5 break-all">
                                                <Mail
                                                    size={12}
                                                    className="text-slate-400 shrink-0"
                                                />
                                                {detailData.profile.email ||
                                                    "—"}
                                            </span>
                                        </div>
                                        <div>
                                            <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                Contact
                                            </span>
                                            <span className="text-xs font-semibold text-slate-800 inline-flex items-center gap-1.5">
                                                <Phone
                                                    size={12}
                                                    className="text-slate-400 shrink-0"
                                                />
                                                {detailData.profile
                                                    .contact_number || "—"}
                                            </span>
                                        </div>
                                        <div className="sm:col-span-2">
                                            <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                Address
                                            </span>
                                            <span className="text-xs font-semibold text-slate-800 inline-flex items-start gap-1.5">
                                                <MapPin
                                                    size={13}
                                                    className="text-slate-400 shrink-0 mt-0.5"
                                                />
                                                {detailData.profile.address ||
                                                    "—"}
                                            </span>
                                        </div>
                                        <div>
                                            <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                Registered
                                            </span>
                                            <span className="text-xs font-semibold text-slate-800">
                                                {detailData.profile
                                                    .registered_at || "—"}
                                            </span>
                                        </div>
                                        <div>
                                            <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                Warranty
                                            </span>
                                            <div className="mt-0.5">
                                                <WarrantyStatusPill
                                                    status={
                                                        detailData.profile
                                                            .warranty_status
                                                    }
                                                    size="xs"
                                                />
                                            </div>
                                        </div>
                                    </div>

                                    {detailData.next_pms && (
                                        <div className="bg-white rounded-xl border border-slate-200 p-4 flex items-center justify-between gap-3">
                                            <div className="flex items-center gap-2.5">
                                                <Calendar
                                                    size={16}
                                                    className="text-[#2563EB]"
                                                />
                                                <div>
                                                    <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                        Next PMS
                                                    </span>
                                                    <span className="text-sm font-bold text-slate-900">
                                                        {
                                                            detailData.next_pms
                                                                .predicted_due_formatted
                                                        }
                                                    </span>
                                                </div>
                                            </div>
                                            <PmsBadge
                                                label={
                                                    detailData.next_pms.urgency
                                                }
                                            />
                                        </div>
                                    )}
                                </div>
                            ) : detailTab === "units" ? (
                                <div className="flex flex-col gap-3">
                                    {(detailData.units || []).length === 0 ? (
                                        <div className="bg-white rounded-xl border border-slate-200 p-8 text-center text-xs text-slate-500">
                                            No AC units recorded for this
                                            customer.
                                        </div>
                                    ) : (
                                        detailData.units.map((u) => {
                                            const isOpen =
                                                expandedUnitKey === u.unit_key;
                                            return (
                                                <div
                                                    key={u.unit_key}
                                                    className="bg-white rounded-xl border border-slate-200 overflow-hidden"
                                                >
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setExpandedUnitKey(
                                                                isOpen
                                                                    ? null
                                                                    : u.unit_key
                                                            )
                                                        }
                                                        className="w-full px-4 py-3 flex items-center justify-between gap-3 text-left hover:bg-slate-50/70 cursor-pointer"
                                                    >
                                                        <div className="flex items-center gap-2.5 min-w-0">
                                                            <div className="w-8 h-8 rounded-lg bg-blue-50 text-[#2563EB] flex items-center justify-center shrink-0">
                                                                <Wind
                                                                    size={15}
                                                                />
                                                            </div>
                                                            <div className="min-w-0">
                                                                <div className="flex items-center gap-1.5 flex-wrap">
                                                                    <span className="text-sm font-bold text-slate-900 truncate">
                                                                        {
                                                                            u.brand
                                                                        }
                                                                        {u.model
                                                                            ? ` ${u.model}`
                                                                            : ""}
                                                                    </span>
                                                                    <span className="text-[10px] font-bold px-2 py-0.5 rounded-md bg-slate-100 text-slate-600">
                                                                        {
                                                                            u.source
                                                                        }
                                                                    </span>
                                                                </div>
                                                                <span className="text-xs text-slate-500">
                                                                    {u.ac_type}
                                                                    {u.horsepower
                                                                        ? ` · ${u.horsepower} HP`
                                                                        : ""}
                                                                    {u.serial_number
                                                                        ? ` · SN ${u.serial_number}`
                                                                        : ""}
                                                                </span>
                                                            </div>
                                                        </div>

                                                        <div className="flex items-center gap-2 shrink-0">
                                                            <WarrantyStatusPill
                                                                status={
                                                                    u.warranty_overall_status
                                                                }
                                                                size="xs"
                                                            />
                                                            {isOpen ? (
                                                                <ChevronUp
                                                                    size={15}
                                                                    className="text-slate-400"
                                                                />
                                                            ) : (
                                                                <ChevronDown
                                                                    size={15}
                                                                    className="text-slate-400"
                                                                />
                                                            )}
                                                        </div>
                                                    </button>

                                                    {isOpen && (
                                                        <div className="px-4 pb-4 pt-2 border-t border-slate-100 bg-slate-50/50 flex flex-col gap-3">
                                                            {/* Compact Specs */}
                                                            <div className="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                                                <div className="bg-white border border-slate-200/80 rounded-lg px-2.5 py-2">
                                                                    <span className="block text-[10px] font-bold uppercase text-slate-400">
                                                                        Type
                                                                    </span>
                                                                    <span className="text-xs font-bold text-slate-800">
                                                                        {u.ac_type ||
                                                                            "—"}
                                                                    </span>
                                                                </div>
                                                                {u.horsepower && (
                                                                    <div className="bg-white border border-slate-200/80 rounded-lg px-2.5 py-2">
                                                                        <span className="block text-[10px] font-bold uppercase text-slate-400">
                                                                            Capacity
                                                                        </span>
                                                                        <span className="text-xs font-bold text-slate-800">
                                                                            {
                                                                                u.horsepower
                                                                            }{" "}
                                                                            HP
                                                                        </span>
                                                                    </div>
                                                                )}
                                                                {u.motor_type && (
                                                                    <div className="bg-white border border-slate-200/80 rounded-lg px-2.5 py-2">
                                                                        <span className="block text-[10px] font-bold uppercase text-slate-400">
                                                                            Motor
                                                                        </span>
                                                                        <span className="text-xs font-bold text-slate-800">
                                                                            {
                                                                                u.motor_type
                                                                            }
                                                                        </span>
                                                                    </div>
                                                                )}
                                                                {u.serial_number && (
                                                                    <div className="bg-white border border-slate-200/80 rounded-lg px-2.5 py-2">
                                                                        <span className="block text-[10px] font-bold uppercase text-slate-400">
                                                                            Serial
                                                                        </span>
                                                                        <span className="text-xs font-mono font-bold text-slate-800">
                                                                            {
                                                                                u.serial_number
                                                                            }
                                                                        </span>
                                                                    </div>
                                                                )}
                                                                {u.install_or_purchase_formatted && (
                                                                    <div className="bg-white border border-slate-200/80 rounded-lg px-2.5 py-2">
                                                                        <span className="block text-[10px] font-bold uppercase text-slate-400">
                                                                            Install /
                                                                            Purchase
                                                                        </span>
                                                                        <span className="text-xs font-bold text-slate-800">
                                                                            {
                                                                                u.install_or_purchase_formatted
                                                                            }
                                                                        </span>
                                                                    </div>
                                                                )}
                                                            </div>

                                                            {/* Conditional Multi-Tier Warranty */}
                                                            <div>
                                                                <div className="flex items-center justify-between gap-2 mb-1.5 flex-wrap">
                                                                    <div className="flex items-center gap-1.5">
                                                                        <ShieldCheck
                                                                            size={13}
                                                                            className="text-[#2563EB]"
                                                                        />
                                                                        <span className="text-[11px] font-bold uppercase tracking-wider text-slate-600">
                                                                            Warranty
                                                                        </span>
                                                                    </div>
                                                                    {u.has_warranty !== false &&
                                                                        u.remaining_ymd_label &&
                                                                        !["None", "Not Applicable", "Expired"].includes(
                                                                            u.warranty_overall_status
                                                                        ) && (
                                                                            <span className="text-[11px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-full">
                                                                                {u.remaining_ymd_label}
                                                                            </span>
                                                                        )}
                                                                </div>
                                                                <WarrantyTiersDisplay
                                                                    tiers={
                                                                        u.has_warranty === false
                                                                            ? []
                                                                            : u.warranty_tiers || []
                                                                    }
                                                                />
                                                            </div>
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })
                                    )}
                                </div>
                            ) : (
                                /* Service History Sub-Tab */
                                <div className="flex flex-col gap-2.5">
                                    {(detailData.service_history || [])
                                        .length === 0 ? (
                                        <div className="bg-white rounded-xl border border-slate-200 p-8 text-center text-xs text-slate-500">
                                            No service history yet.
                                        </div>
                                    ) : (
                                        detailData.service_history.map((b) => {
                                            const isOpen =
                                                expandedBookingId ===
                                                b.booking_id;
                                            return (
                                                <div
                                                    key={b.booking_id}
                                                    className="bg-white rounded-xl border border-slate-200 overflow-hidden"
                                                >
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setExpandedBookingId(
                                                                isOpen
                                                                    ? null
                                                                    : b.booking_id
                                                            )
                                                        }
                                                        className="w-full px-4 py-3 flex items-center justify-between gap-3 text-left hover:bg-slate-50/70 cursor-pointer"
                                                    >
                                                        <div className="min-w-0">
                                                            <div className="flex items-center gap-2 flex-wrap">
                                                                <span className="text-[11px] font-mono font-bold text-[#2563EB]">
                                                                    {
                                                                        b.booking_ref
                                                                    }
                                                                </span>
                                                                <span className="text-sm font-bold text-slate-900 truncate">
                                                                    {
                                                                        b.service_name
                                                                    }
                                                                </span>
                                                            </div>
                                                            <div className="flex items-center gap-2 text-xs text-slate-500 mt-0.5 flex-wrap">
                                                                <span className="inline-flex items-center gap-1">
                                                                    <Clock
                                                                        size={11}
                                                                    />
                                                                    {b.scheduled_date_formatted ||
                                                                        "—"}
                                                                </span>
                                                                <span>·</span>
                                                                <span className="inline-flex items-center gap-1">
                                                                    <Wrench
                                                                        size={11}
                                                                    />
                                                                    {
                                                                        b.assigned_display
                                                                    }
                                                                </span>
                                                            </div>
                                                        </div>

                                                        <div className="flex items-center gap-2 shrink-0">
                                                            {b.total_amount !==
                                                                null && (
                                                                <span className="text-xs font-extrabold text-slate-900">
                                                                    {formatCurrency(
                                                                        b.total_amount
                                                                    )}
                                                                </span>
                                                            )}
                                                            <StatusBadge
                                                                status={
                                                                    b.booking_status
                                                                }
                                                            />
                                                            {isOpen ? (
                                                                <ChevronUp
                                                                    size={14}
                                                                    className="text-slate-400"
                                                                />
                                                            ) : (
                                                                <ChevronDown
                                                                    size={14}
                                                                    className="text-slate-400"
                                                                />
                                                            )}
                                                        </div>
                                                    </button>

                                                    {isOpen && (
                                                        <div className="px-4 pb-3.5 pt-2.5 border-t border-slate-100 bg-slate-50/50 text-xs text-slate-700 flex flex-col gap-2">
                                                            <div className="flex flex-wrap gap-3">
                                                                {b.payment_status && (
                                                                    <span>
                                                                        <strong>
                                                                            Payment:
                                                                        </strong>{" "}
                                                                        {
                                                                            b.payment_status
                                                                        }
                                                                        {b.payment_method
                                                                            ? ` (${b.payment_method})`
                                                                            : ""}
                                                                    </span>
                                                                )}
                                                                {b.receipt_number && (
                                                                    <span>
                                                                        <strong>
                                                                            Receipt:
                                                                        </strong>{" "}
                                                                        <span className="font-mono">
                                                                            {
                                                                                b.receipt_number
                                                                            }
                                                                        </span>
                                                                    </span>
                                                                )}
                                                                {b.next_pms_formatted && (
                                                                    <span>
                                                                        <strong>
                                                                            Next
                                                                            PMS:
                                                                        </strong>{" "}
                                                                        {
                                                                            b.next_pms_formatted
                                                                        }
                                                                    </span>
                                                                )}
                                                            </div>
                                                            {Array.isArray(
                                                                b.units_data
                                                            ) &&
                                                                b.units_data
                                                                    .length >
                                                                    0 && (
                                                                    <div className="flex flex-wrap gap-1.5">
                                                                        {b.units_data.map(
                                                                            (
                                                                                u,
                                                                                idx
                                                                            ) => (
                                                                                <span
                                                                                    key={
                                                                                        idx
                                                                                    }
                                                                                    className="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[11px] font-medium"
                                                                                >
                                                                                    {u.brand ||
                                                                                        ""}{" "}
                                                                                    {u.unit_type ||
                                                                                        u.ac_type ||
                                                                                        "AC Unit"}
                                                                                    {u.horsepower
                                                                                        ? ` (${u.horsepower} HP)`
                                                                                        : ""}
                                                                                </span>
                                                                            )
                                                                        )}
                                                                    </div>
                                                                )}
                                                            {b.notes && (
                                                                <p className="m-0 text-slate-600">
                                                                    <strong>
                                                                        Notes:
                                                                    </strong>{" "}
                                                                    {b.notes}
                                                                </p>
                                                            )}
                                                            {b.cancellation_reason && (
                                                                <p className="m-0 text-rose-600">
                                                                    <strong>
                                                                        Cancelled:
                                                                    </strong>{" "}
                                                                    {
                                                                        b.cancellation_reason
                                                                    }
                                                                </p>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })
                                    )}
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
