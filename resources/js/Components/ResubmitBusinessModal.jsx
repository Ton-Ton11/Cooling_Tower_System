import { useEffect, useMemo, useState } from "react";
import {
    AlertCircle,
    Briefcase,
    Building2,
    CheckCircle2,
    Clock,
    ExternalLink,
    FileCheck,
    FileText,
    Loader2,
    Mail,
    MapPin,
    Phone,
    Upload,
    User,
    X,
} from "lucide-react";
import GeospatialAddressAutocomplete, {
    composeStructuredAddress,
} from "./GeospatialAddressAutocomplete";
import InputError from "./InputError";
import {
    BUSINESS_MAX_DAILY_ATTEMPTS,
    CUSTOMER_ENDPOINTS,
    extractErrorMessage,
    getBusinessFieldLabel,
    parseStructuredBusinessAddress,
} from "../utils/superAdmin";

function formatTinValue(val) {
    const raw = String(val || "").replace(/[^0-9]/g, "").slice(0, 12);
    if (raw.length <= 3) return raw;
    if (raw.length <= 6) return `${raw.slice(0, 3)}-${raw.slice(3)}`;
    if (raw.length <= 9) return `${raw.slice(0, 3)}-${raw.slice(3, 6)}-${raw.slice(6)}`;
    return `${raw.slice(0, 3)}-${raw.slice(3, 6)}-${raw.slice(6, 9)}-${raw.slice(9, 12)}`;
}

export default function ResubmitBusinessModal({
    isOpen,
    onClose,
    user,
    onSuccess,
    addToast,
}) {
    const maxAttempts = Number(user?.max_daily_attempts || BUSINESS_MAX_DAILY_ATTEMPTS);
    const remainingAttempts =
        typeof user?.remaining_daily_attempts === "number"
            ? user.remaining_daily_attempts
            : maxAttempts;
    const canResubmit = remainingAttempts > 0;
    const currentAttemptNumber = Math.min(maxAttempts, maxAttempts - remainingAttempts + 1);

    const flaggedFields = useMemo(
        () =>
            Array.isArray(user?.verification_invalid_fields)
                ? user.verification_invalid_fields
                : [],
        [user?.verification_invalid_fields]
    );
    const hasSpecificInvalidFields = flaggedFields.length > 0;
    const isFieldEditable = (key) =>
        !hasSpecificInvalidFields || flaggedFields.includes(key);

    const buildInitialForm = (srcUser) => {
        const parsedAddr =
            srcUser?.structured_address || parseStructuredBusinessAddress(srcUser?.address);
        return {
            company_name: srcUser?.company_name || "",
            tin: srcUser?.tin || "",
            given_name: srcUser?.given_name || "",
            last_name: srcUser?.last_name || "",
            representative_role: srcUser?.representative_role || "",
            contact_number: srcUser?.contact_number || "",
            email: srcUser?.email || "",
            street_house: parsedAddr.street_house || "",
            barangay: parsedAddr.barangay || "",
            city: parsedAddr.city || "",
            province: parsedAddr.province || "",
            landmark: parsedAddr.landmark || "",
            address: srcUser?.address || "",
        };
    };

    const [formData, setFormData] = useState(() => buildInitialForm(user));
    const [permitFile, setPermitFile] = useState(null);
    const [permitFileName, setPermitFileName] = useState("");
    const [loading, setLoading] = useState(false);
    const [errors, setErrors] = useState({});
    const [generalError, setGeneralError] = useState("");

    useEffect(() => {
        if (isOpen && user) {
            setFormData(buildInitialForm(user));
            setPermitFile(null);
            setPermitFileName("");
            setErrors({});
            setGeneralError("");
        }
    }, [isOpen, user]);

    if (!isOpen || !user) return null;

    const handleInputChange = (field, value) => {
        setFormData((prev) => ({ ...prev, [field]: value }));
        if (errors[field]) {
            setErrors((prev) => {
                const next = { ...prev };
                delete next[field];
                return next;
            });
        }
    };

    const handleFileChange = (e) => {
        const file = e.target.files?.[0];
        if (!file) return;

        if (file.size > 5 * 1024 * 1024) {
            setErrors((prev) => ({
                ...prev,
                business_permit: "File must not exceed 5MB.",
            }));
            return;
        }

        const validTypes = ["application/pdf", "image/jpeg", "image/png", "image/jpg"];
        const ext = file.name.split(".").pop()?.toLowerCase();
        if (!validTypes.includes(file.type) && !["pdf", "jpg", "jpeg", "png"].includes(ext)) {
            setErrors((prev) => ({
                ...prev,
                business_permit: "Only PDF, JPG, and PNG files are accepted.",
            }));
            return;
        }

        setPermitFile(file);
        setPermitFileName(file.name);
        if (errors.business_permit) {
            setErrors((prev) => {
                const next = { ...prev };
                delete next.business_permit;
                return next;
            });
        }
    };

    const geoAddressEditable =
        isFieldEditable("barangay") || isFieldEditable("city") || isFieldEditable("province");
    const anyAddressEditable =
        geoAddressEditable || isFieldEditable("street_house") || isFieldEditable("landmark");

    const fieldLabelBadge = (key) => {
        if (!hasSpecificInvalidFields) return null;
        return flaggedFields.includes(key) ? (
            <span className="ml-1.5 text-[10px] font-bold px-1.5 py-0.5 rounded bg-red-100 text-red-700 border border-red-200 normal-case tracking-normal">
                Invalid
            </span>
        ) : (
            <span className="ml-1.5 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 normal-case tracking-normal">
                Locked
            </span>
        );
    };

    const inputClassFor = (key) =>
        isFieldEditable(key)
            ? `w-full px-3.5 py-2.5 bg-white border rounded-xl text-xs font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-600 transition ${
                  hasSpecificInvalidFields ? "border-red-300" : "border-slate-200"
              }`
            : "w-full px-3.5 py-2.5 bg-slate-100 border border-slate-200 rounded-xl text-xs font-medium text-slate-500 cursor-not-allowed";

    const handleSubmit = async (e) => {
        e.preventDefault();
        setGeneralError("");
        setErrors({});

        if (!canResubmit) {
            setGeneralError(
                `You have reached the daily limit of ${maxAttempts} verification attempts. Please try again tomorrow.`
            );
            return;
        }

        const newErrors = {};
        if (isFieldEditable("company_name") && !formData.company_name.trim()) {
            newErrors.company_name = "Company Name is required.";
        }
        if (isFieldEditable("given_name") && !formData.given_name.trim()) {
            newErrors.given_name = "First Name is required.";
        }
        if (isFieldEditable("last_name") && !formData.last_name.trim()) {
            newErrors.last_name = "Last Name is required.";
        }
        if (isFieldEditable("representative_role") && !formData.representative_role.trim()) {
            newErrors.representative_role = "Job Title / Role is required.";
        }
        if (isFieldEditable("tin")) {
            const digits = formData.tin.replace(/[^0-9]/g, "");
            if (!digits) {
                newErrors.tin = "TIN is required.";
            } else if (digits.length !== 9 && digits.length !== 12) {
                newErrors.tin = "TIN must contain 9 or 12 digits.";
            }
        }
        if (isFieldEditable("contact_number") && !formData.contact_number.trim()) {
            newErrors.contact_number = "Contact Number is required.";
        }
        if (isFieldEditable("email")) {
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(formData.email.trim())) {
                newErrors.email = "Enter a valid corporate email address.";
            }
        }
        if (isFieldEditable("street_house") && !formData.street_house.trim()) {
            newErrors.street_house = "Street / Building address is required.";
        }
        if (isFieldEditable("barangay") && !formData.barangay.trim()) {
            newErrors.barangay = "Barangay is required.";
        }
        if (isFieldEditable("city") && !formData.city.trim()) {
            newErrors.city = "City is required.";
        }
        if (isFieldEditable("province") && !formData.province.trim()) {
            newErrors.province = "Province is required.";
        }
        if (hasSpecificInvalidFields && flaggedFields.includes("business_permit") && !permitFile) {
            newErrors.business_permit = "Please upload a replacement business registration proof.";
        }

        if (Object.keys(newErrors).length > 0) {
            setErrors(newErrors);
            return;
        }

        setLoading(true);
        try {
            const payload = new FormData();
            if (isFieldEditable("company_name")) payload.append("company_name", formData.company_name.trim());
            if (isFieldEditable("tin")) payload.append("tin", formData.tin.trim());
            if (isFieldEditable("given_name")) payload.append("given_name", formData.given_name.trim());
            if (isFieldEditable("last_name")) payload.append("last_name", formData.last_name.trim());
            if (isFieldEditable("representative_role")) payload.append("representative_role", formData.representative_role.trim());
            if (isFieldEditable("contact_number")) payload.append("contact_number", formData.contact_number.trim());
            if (isFieldEditable("email")) payload.append("email", formData.email.trim());
            if (isFieldEditable("street_house")) payload.append("street_house", formData.street_house.trim());
            if (isFieldEditable("barangay")) payload.append("barangay", formData.barangay.trim());
            if (isFieldEditable("city")) payload.append("city", formData.city.trim());
            if (isFieldEditable("province")) payload.append("province", formData.province.trim());
            if (isFieldEditable("landmark")) payload.append("landmark", formData.landmark.trim());
            payload.append(
                "address",
                composeStructuredAddress(formData) || formData.address.trim()
            );

            if (permitFile && isFieldEditable("business_permit")) {
                payload.append("business_permit", permitFile);
            }

            const { data: resData } = await window.axios.post(
                CUSTOMER_ENDPOINTS.resubmitBusinessVerification,
                payload,
                { headers: { "Content-Type": "multipart/form-data" } }
            );

            addToast?.(
                resData?.message || "Business details re-submitted for verification.",
                "success"
            );
            onSuccess?.(resData?.user || null);
            onClose();
        } catch (err) {
            const validationErrors = err?.response?.data?.errors;
            if (validationErrors && typeof validationErrors === "object") {
                const mapped = {};
                for (const [key, msgList] of Object.entries(validationErrors)) {
                    mapped[key] = Array.isArray(msgList) ? msgList[0] : msgList;
                }
                setErrors(mapped);
            }
            const fallbackMsg = extractErrorMessage(
                err,
                "Failed to re-submit verification details."
            );
            setGeneralError(fallbackMsg);
            addToast?.(fallbackMsg, "error");
        } finally {
            setLoading(false);
        }
    };

    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm overflow-y-auto"
            role="dialog"
            aria-modal="true"
        >
            <div
                className="bg-white rounded-xl shadow-xl max-w-2xl w-full border border-[#E2E8F0] overflow-hidden flex flex-col my-6 max-h-[90vh]"
                onClick={(e) => e.stopPropagation()}
            >
                {/* Header */}
                <div className="px-6 py-4 bg-[#10213F] text-white flex items-center justify-between shrink-0">
                    <div className="flex items-center gap-3">
                        <div className="w-9 h-9 rounded-xl bg-white/10 border border-white/20 flex items-center justify-center shrink-0">
                            <Building2 className="w-5 h-5 text-blue-400" />
                        </div>
                        <div>
                            <div className="flex items-center gap-2 flex-wrap">
                                <h3 className="text-base font-bold tracking-tight">
                                    Resubmit Business Details
                                </h3>
                                <span
                                    className={`text-[11px] font-bold px-2.5 py-0.5 rounded-full border ${
                                        canResubmit
                                            ? "bg-blue-500/20 text-blue-200 border-blue-400/30"
                                            : "bg-red-500/20 text-red-200 border-red-400/30"
                                    }`}
                                >
                                    Attempt {currentAttemptNumber} of {maxAttempts} Today
                                </span>
                            </div>
                            <p className="text-xs text-slate-300 mt-0.5">
                                {hasSpecificInvalidFields
                                    ? "Update only the fields flagged as invalid and resubmit."
                                    : "Update your business details and resubmit for review."}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={loading}
                        aria-label="Close modal"
                        className="w-8 h-8 rounded-full flex items-center justify-center text-slate-300 hover:text-white hover:bg-white/10 transition"
                    >
                        <X className="w-5 h-5" />
                    </button>
                </div>

                {/* Body */}
                <form
                    onSubmit={handleSubmit}
                    className="p-6 overflow-y-auto space-y-4 text-xs text-slate-700 flex-1"
                >
                    {/* Reason & Flagged Invalid Fields */}
                    {(user.verification_rejection_reason || hasSpecificInvalidFields) && (
                        <div className="p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-950 flex items-start gap-3">
                            <AlertCircle className="w-4 h-4 text-red-600 shrink-0 mt-0.5" />
                            <div className="space-y-1.5 flex-1">
                                {user.verification_rejection_reason && (
                                    <p className="text-red-800 leading-relaxed">
                                        <strong>Reason:</strong> {user.verification_rejection_reason}
                                    </p>
                                )}
                                {hasSpecificInvalidFields && (
                                    <div className="flex items-center gap-1.5 flex-wrap">
                                        <span className="font-bold text-[11px] text-red-900">
                                            Fields to Update:
                                        </span>
                                        {flaggedFields.map((key) => (
                                            <span
                                                key={key}
                                                className="text-[10px] font-bold px-2 py-0.5 rounded bg-white border border-red-200 text-red-700"
                                            >
                                                {getBusinessFieldLabel(key)}
                                            </span>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                    )}

                    {/* Daily Limit Counter */}
                    <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <Clock className="w-4 h-4 text-slate-500 shrink-0" />
                            <span className="text-slate-600 text-xs">
                                {canResubmit
                                    ? `${remainingAttempts} of ${maxAttempts} daily attempts remaining`
                                    : `Daily limit reached (${maxAttempts}/${maxAttempts}). Try again tomorrow.`}
                            </span>
                        </div>
                        <span
                            className={`px-2 py-0.5 rounded-md font-mono font-bold text-xs ${
                                canResubmit
                                    ? "bg-blue-100 text-blue-800"
                                    : "bg-red-100 text-red-800"
                            }`}
                        >
                            {remainingAttempts}/{maxAttempts} Left
                        </span>
                    </div>

                    {generalError && (
                        <div className="p-3 rounded-xl bg-red-50 border border-red-200 text-red-800 text-xs font-medium flex items-center gap-2">
                            <AlertCircle className="w-4 h-4 text-red-600 shrink-0" />
                            <span>{generalError}</span>
                        </div>
                    )}

                    {/* Group 1: Company & TIN */}
                    <div className="p-4 rounded-xl bg-slate-50/70 border border-slate-200 space-y-3">
                        <span className="text-[11px] font-bold uppercase tracking-wider text-[#14224A] flex items-center gap-1.5">
                            <Building2 className="size-3.5 text-blue-600" />
                            Company Details
                        </span>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div className="space-y-1">
                                <label className="text-[11px] font-bold text-slate-700 block" htmlFor="re_company_name">
                                    Company Name {fieldLabelBadge("company_name")}
                                </label>
                                <input
                                    id="re_company_name"
                                    type="text"
                                    value={formData.company_name}
                                    disabled={!canResubmit || loading || !isFieldEditable("company_name")}
                                    onChange={(e) => handleInputChange("company_name", e.target.value)}
                                    className={inputClassFor("company_name")}
                                />
                                <InputError message={errors.company_name} className="text-xs" />
                            </div>
                            <div className="space-y-1">
                                <label className="text-[11px] font-bold text-slate-700 block" htmlFor="re_tin">
                                    TIN {fieldLabelBadge("tin")}
                                </label>
                                <div className="relative">
                                    <FileText className="absolute left-3 top-1/2 -translate-y-1/2 size-3.5 text-slate-400 pointer-events-none" />
                                    <input
                                        id="re_tin"
                                        type="text"
                                        maxLength={15}
                                        value={formData.tin}
                                        disabled={!canResubmit || loading || !isFieldEditable("tin")}
                                        onChange={(e) => handleInputChange("tin", formatTinValue(e.target.value))}
                                        className={`${inputClassFor("tin")} pl-9 font-mono`}
                                    />
                                </div>
                                <InputError message={errors.tin} className="text-xs" />
                            </div>
                        </div>
                    </div>

                    {/* Group 2: Authorized Representative */}
                    <div className="p-4 rounded-xl bg-slate-50/70 border border-slate-200 space-y-3">
                        <span className="text-[11px] font-bold uppercase tracking-wider text-[#14224A] flex items-center gap-1.5">
                            <User className="size-3.5 text-blue-600" />
                            Representative & Account
                        </span>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div className="space-y-1">
                                <label className="text-[11px] font-bold text-slate-700 block" htmlFor="re_given_name">
                                    First Name {fieldLabelBadge("given_name")}
                                </label>
                                <input
                                    id="re_given_name"
                                    type="text"
                                    value={formData.given_name}
                                    disabled={!canResubmit || loading || !isFieldEditable("given_name")}
                                    onChange={(e) => handleInputChange("given_name", e.target.value)}
                                    className={inputClassFor("given_name")}
                                />
                                <InputError message={errors.given_name} className="text-xs" />
                            </div>
                            <div className="space-y-1">
                                <label className="text-[11px] font-bold text-slate-700 block" htmlFor="re_last_name">
                                    Last Name {fieldLabelBadge("last_name")}
                                </label>
                                <input
                                    id="re_last_name"
                                    type="text"
                                    value={formData.last_name}
                                    disabled={!canResubmit || loading || !isFieldEditable("last_name")}
                                    onChange={(e) => handleInputChange("last_name", e.target.value)}
                                    className={inputClassFor("last_name")}
                                />
                                <InputError message={errors.last_name} className="text-xs" />
                            </div>
                            <div className="space-y-1">
                                <label className="text-[11px] font-bold text-slate-700 block" htmlFor="re_role">
                                    Job Title / Role {fieldLabelBadge("representative_role")}
                                </label>
                                <div className="relative">
                                    <Briefcase className="absolute left-3 top-1/2 -translate-y-1/2 size-3.5 text-slate-400 pointer-events-none" />
                                    <input
                                        id="re_role"
                                        type="text"
                                        value={formData.representative_role}
                                        disabled={!canResubmit || loading || !isFieldEditable("representative_role")}
                                        onChange={(e) => handleInputChange("representative_role", e.target.value)}
                                        className={`${inputClassFor("representative_role")} pl-9`}
                                    />
                                </div>
                                <InputError message={errors.representative_role} className="text-xs" />
                            </div>
                            <div className="space-y-1">
                                <label className="text-[11px] font-bold text-slate-700 block" htmlFor="re_contact">
                                    Contact Number {fieldLabelBadge("contact_number")}
                                </label>
                                <div className="relative">
                                    <Phone className="absolute left-3 top-1/2 -translate-y-1/2 size-3.5 text-slate-400 pointer-events-none" />
                                    <input
                                        id="re_contact"
                                        type="tel"
                                        maxLength={20}
                                        value={formData.contact_number}
                                        disabled={!canResubmit || loading || !isFieldEditable("contact_number")}
                                        onChange={(e) => handleInputChange("contact_number", e.target.value)}
                                        className={`${inputClassFor("contact_number")} pl-9`}
                                    />
                                </div>
                                <InputError message={errors.contact_number} className="text-xs" />
                            </div>
                        </div>
                        <div className="space-y-1">
                            <label className="text-[11px] font-bold text-slate-700 block" htmlFor="re_email">
                                Corporate Email {fieldLabelBadge("email")}
                            </label>
                            <div className="relative">
                                <Mail className="absolute left-3 top-1/2 -translate-y-1/2 size-3.5 text-slate-400 pointer-events-none" />
                                <input
                                    id="re_email"
                                    type="email"
                                    value={formData.email}
                                    disabled={!canResubmit || loading || !isFieldEditable("email")}
                                    onChange={(e) => handleInputChange("email", e.target.value)}
                                    className={`${inputClassFor("email")} pl-9`}
                                />
                            </div>
                            <InputError message={errors.email} className="text-xs" />
                        </div>
                    </div>

                    {/* Group 3: Operating Address */}
                    <div className="p-4 rounded-xl bg-slate-50/70 border border-slate-200 space-y-3">
                        <span className="text-[11px] font-bold uppercase tracking-wider text-[#14224A] flex items-center gap-1.5">
                            <MapPin className="size-3.5 text-blue-600" />
                            Operating Address
                        </span>

                        {geoAddressEditable && (!hasSpecificInvalidFields || isFieldEditable("street_house")) ? (
                            <GeospatialAddressAutocomplete
                                id="re_address"
                                structured={true}
                                allowOutsideSave={true}
                                structuredValues={{
                                    street_house: formData.street_house,
                                    barangay: formData.barangay,
                                    city: formData.city,
                                    province: formData.province,
                                    landmark: formData.landmark,
                                }}
                                structuredErrors={{
                                    street_house: errors.street_house,
                                    barangay: errors.barangay,
                                    city: errors.city,
                                    province: errors.province,
                                    landmark: errors.landmark,
                                }}
                                onStructuredChange={(nextFields, composedAddress) => {
                                    setFormData((prev) => ({
                                        ...prev,
                                        street_house: isFieldEditable("street_house") ? nextFields.street_house : prev.street_house,
                                        barangay: isFieldEditable("barangay") ? nextFields.barangay : prev.barangay,
                                        city: isFieldEditable("city") ? nextFields.city : prev.city,
                                        province: isFieldEditable("province") ? nextFields.province : prev.province,
                                        landmark: isFieldEditable("landmark") ? nextFields.landmark : prev.landmark,
                                        address: composedAddress,
                                    }));
                                }}
                                error={errors.address}
                            />
                        ) : (
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div className="sm:col-span-2 space-y-1">
                                    <label className="text-[11px] font-bold text-slate-700 block" htmlFor="re_street">
                                        Street / Building {fieldLabelBadge("street_house")}
                                    </label>
                                    <input
                                        id="re_street"
                                        type="text"
                                        value={formData.street_house}
                                        disabled={!canResubmit || loading || !isFieldEditable("street_house")}
                                        onChange={(e) => handleInputChange("street_house", e.target.value)}
                                        className={inputClassFor("street_house")}
                                    />
                                    <InputError message={errors.street_house} className="text-xs" />
                                </div>
                                <div className="space-y-1">
                                    <label className="text-[11px] font-bold text-slate-700 block" htmlFor="re_barangay">
                                        Barangay {fieldLabelBadge("barangay")}
                                    </label>
                                    <input
                                        id="re_barangay"
                                        type="text"
                                        value={formData.barangay}
                                        disabled={!canResubmit || loading || !isFieldEditable("barangay")}
                                        onChange={(e) => handleInputChange("barangay", e.target.value)}
                                        className={inputClassFor("barangay")}
                                    />
                                    <InputError message={errors.barangay} className="text-xs" />
                                </div>
                                <div className="space-y-1">
                                    <label className="text-[11px] font-bold text-slate-700 block" htmlFor="re_city">
                                        City {fieldLabelBadge("city")}
                                    </label>
                                    <input
                                        id="re_city"
                                        type="text"
                                        value={formData.city}
                                        disabled={!canResubmit || loading || !isFieldEditable("city")}
                                        onChange={(e) => handleInputChange("city", e.target.value)}
                                        className={inputClassFor("city")}
                                    />
                                    <InputError message={errors.city} className="text-xs" />
                                </div>
                                <div className="space-y-1">
                                    <label className="text-[11px] font-bold text-slate-700 block" htmlFor="re_province">
                                        Province {fieldLabelBadge("province")}
                                    </label>
                                    <input
                                        id="re_province"
                                        type="text"
                                        value={formData.province}
                                        disabled={!canResubmit || loading || !isFieldEditable("province")}
                                        onChange={(e) => handleInputChange("province", e.target.value)}
                                        className={inputClassFor("province")}
                                    />
                                    <InputError message={errors.province} className="text-xs" />
                                </div>
                                <div className="space-y-1">
                                    <label className="text-[11px] font-bold text-slate-700 block" htmlFor="re_landmark">
                                        Landmark {fieldLabelBadge("landmark")}
                                    </label>
                                    <input
                                        id="re_landmark"
                                        type="text"
                                        value={formData.landmark}
                                        disabled={!canResubmit || loading || !isFieldEditable("landmark")}
                                        onChange={(e) => handleInputChange("landmark", e.target.value)}
                                        className={inputClassFor("landmark")}
                                    />
                                    <InputError message={errors.landmark} className="text-xs" />
                                </div>
                            </div>
                        )}
                        {!anyAddressEditable && formData.address && (
                            <p className="text-[11px] text-slate-500">
                                Current address: {formData.address}
                            </p>
                        )}
                    </div>

                    {/* Group 4: Business Proof */}
                    <div className="space-y-2">
                        <label className="text-[11px] font-bold text-slate-700 block">
                            Business Proof (DTI / SEC / Mayor&apos;s Permit) {fieldLabelBadge("business_permit")}
                        </label>
                        {user.business_permit_url && (
                            <div className="p-2.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between text-xs">
                                <div className="flex items-center gap-2">
                                    <FileCheck className="w-4 h-4 text-emerald-600 shrink-0" />
                                    <span className="text-slate-700 font-medium">Current proof on file</span>
                                </div>
                                <a
                                    href={user.business_permit_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-1 text-blue-600 hover:underline font-bold"
                                >
                                    <span>View</span>
                                    <ExternalLink className="w-3.5 h-3.5" />
                                </a>
                            </div>
                        )}

                        {isFieldEditable("business_permit") && (
                            <label
                                className={`block border-2 border-dashed rounded-xl p-4 text-center transition cursor-pointer ${
                                    permitFile
                                        ? "border-emerald-300 bg-emerald-50/50"
                                        : hasSpecificInvalidFields
                                        ? "border-red-300 hover:border-red-400 bg-red-50/20"
                                        : "border-slate-200 hover:border-blue-400 hover:bg-blue-50/20"
                                }`}
                            >
                                <input
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    onChange={handleFileChange}
                                    disabled={!canResubmit || loading}
                                    className="hidden"
                                />
                                <div className="flex flex-col items-center gap-1 text-slate-500">
                                    <Upload className={`w-5 h-5 ${permitFile ? "text-emerald-600" : "text-blue-500"}`} />
                                    {permitFile ? (
                                        <span className="font-bold text-emerald-900 text-xs">{permitFileName}</span>
                                    ) : (
                                        <span className="font-semibold text-slate-700 text-xs">
                                            Upload updated proof (PDF, JPG, PNG • Max 5MB)
                                        </span>
                                    )}
                                </div>
                            </label>
                        )}
                        <InputError message={errors.business_permit} className="text-xs" />
                    </div>

                    {/* Footer */}
                    <div className="pt-4 border-t border-slate-100 flex items-center justify-end gap-3 shrink-0">
                        <button
                            type="button"
                            onClick={onClose}
                            disabled={loading}
                            className="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold text-xs hover:bg-slate-50 transition"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={!canResubmit || loading}
                            className="px-5 py-2 rounded-xl bg-[#14224A] hover:bg-[#1E2F5F] text-white font-bold text-xs shadow-sm transition flex items-center gap-2 disabled:bg-slate-300 disabled:cursor-not-allowed cursor-pointer"
                        >
                            {loading ? (
                                <>
                                    <Loader2 className="w-4 h-4 animate-spin text-white" />
                                    <span>Submitting...</span>
                                </>
                            ) : (
                                <>
                                    <CheckCircle2 className="w-4 h-4 text-emerald-400" />
                                    <span>Resubmit</span>
                                </>
                            )}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}
