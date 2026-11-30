import React, { useEffect, useRef, useState } from "react";
import { usePage } from "@inertiajs/react";
import {
    Camera,
    Trash2,
    Mail,
    Phone,
    MapPin,
    Calendar,
    ShieldCheck,
    Lock,
    Eye,
    EyeOff,
    CheckCircle2,
    User as UserIcon,
    Sparkles,
    Building2,
    Briefcase,
    FileText,
    ExternalLink,
    Clock,
    AlertTriangle,
    Upload,
} from "lucide-react";
import { formatStorageUrl, getInitials } from "../../utils/superAdmin";
import GeospatialAddressAutocomplete from "../../Components/GeospatialAddressAutocomplete";
import logo from "../../../imports/cooling_tower_airconditioning_services_logo-1.jpg";

export default function UserProfileSettings({ addToast, initialPayload = null }) {
    const { auth = {} } = usePage().props;
    const authUser = auth.user || {};

    const [loading, setLoading] = useState(!initialPayload);
    const [savingProfile, setSavingProfile] = useState(false);
    const [removingPhoto, setRemovingPhoto] = useState(false);
    const [savingPassword, setSavingPassword] = useState(false);

    const [profileData, setProfileData] = useState(() => ({
        user: initialPayload?.user || {
            user_id: authUser.user_id,
            role_id: authUser.role_id,
            is_head_technician: authUser.is_head_technician,
            account_type: authUser.account_type || "individual",
            is_business_account: Boolean(authUser.is_business_account || authUser.account_type === "business"),
            is_business_verified: Boolean(authUser.is_business_verified),
            company_name: authUser.company_name || "",
            representative_role: authUser.representative_role || "",
            tin: authUser.tin || "",
            business_permit_path: authUser.business_permit_path || "",
            business_permit_url: authUser.business_permit_url || null,
            verification_status: authUser.verification_status || "approved",
            verification_rejection_reason: authUser.verification_rejection_reason || "",
            verified_at: authUser.verified_at || "",
            given_name: authUser.given_name || "",
            middle_name: authUser.middle_name || "",
            last_name: authUser.last_name || "",
            name: authUser.name || "",
            email: authUser.email || "",
            contact_number: authUser.contact_number || "",
            address: authUser.address || "",
            birthdate: authUser.birthdate ? String(authUser.birthdate).slice(0, 10) : "",
            sex: authUser.sex || "Male",
            is_active: authUser.is_active ?? true,
            profile_photo_url: authUser.profile_photo_url || null,
            created_at: "",
        },
        role_meta: initialPayload?.role_meta || {
            role_label: auth.isHeadTechnician
                ? "Head Technician"
                : auth.role_name || "User",
            department: "Cooling Tower Operations",
            description: "Manage your personal profile, contact details, and account security settings.",
            badge_tone: "blue",
        },
        highlights: initialPayload?.highlights || [],
        certifications: initialPayload?.certifications || [],
    }));

    const [form, setForm] = useState({
        given_name: profileData.user.given_name || "",
        middle_name: profileData.user.middle_name || "",
        last_name: profileData.user.last_name || "",
        birthdate: profileData.user.birthdate ? String(profileData.user.birthdate).slice(0, 10) : "",
        sex: profileData.user.sex || "Male",
        contact_number: profileData.user.contact_number || "",
        address: profileData.user.address || "",
        email: profileData.user.email || "",
    });

    const [selectedFile, setSelectedFile] = useState(null);
    const [photoPreview, setPhotoPreview] = useState(null);
    const [formErrors, setFormErrors] = useState({});

    const [bizForm, setBizForm] = useState({
        company_name: profileData.user.company_name || "",
        tin: profileData.user.tin || "",
        given_name: profileData.user.given_name || "",
        last_name: profileData.user.last_name || "",
        representative_role: profileData.user.representative_role || "",
        address: profileData.user.address || "",
    });
    const [selectedBizFile, setSelectedBizFile] = useState(null);
    const [savingBusiness, setSavingBusiness] = useState(false);
    const [bizErrors, setBizErrors] = useState({});

    const [passwordForm, setPasswordForm] = useState({
        current_password: "",
        password: "",
        password_confirmation: "",
    });
    const [passwordErrors, setPasswordErrors] = useState({});
    const [showPasswords, setShowPasswords] = useState(false);

    const fileInputRef = useRef(null);
    const bizFileInputRef = useRef(null);

    const notify = (msg, type = "success") => {
        if (addToast) {
            addToast(msg, type);
        }
    };

    const syncFromPayload = (payload) => {
        if (!payload?.user) return;
        setProfileData({
            user: payload.user,
            role_meta: payload.role_meta || profileData.role_meta,
            highlights: payload.highlights || [],
            certifications: payload.certifications || [],
        });
        setForm({
            given_name: payload.user.given_name || "",
            middle_name: payload.user.middle_name || "",
            last_name: payload.user.last_name || "",
            birthdate: payload.user.birthdate ? String(payload.user.birthdate).slice(0, 10) : "",
            sex: payload.user.sex || "Male",
            contact_number: payload.user.contact_number || "",
            address: payload.user.address || "",
            email: payload.user.email || "",
        });
        setBizForm({
            company_name: payload.user.company_name || "",
            tin: payload.user.tin || "",
            given_name: payload.user.given_name || "",
            last_name: payload.user.last_name || "",
            representative_role: payload.user.representative_role || "",
            address: payload.user.address || "",
        });
        window.dispatchEvent(new CustomEvent("profile-updated", { detail: payload.user }));
    };

    const fetchProfileData = async () => {
        try {
            setLoading(true);
            const { data } = await window.axios.get("/profile/data");
            syncFromPayload(data);
        } catch {
            // Keep fallback auth user state if offline
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        if (!initialPayload) {
            fetchProfileData();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const handleFileSelect = (e) => {
        const file = e.target.files?.[0];
        if (!file) return;

        if (file.size > 4 * 1024 * 1024) {
            notify("Please choose an image smaller than 4 MB.", "error");
            return;
        }

        setSelectedFile(file);
        const objectUrl = URL.createObjectURL(file);
        setPhotoPreview(objectUrl);
    };

    const handlePhotoUpload = async () => {
        if (!selectedFile) return;
        setSavingProfile(true);

        try {
            const fd = new FormData();
            fd.append("profile_photo", selectedFile);

            const { data } = await window.axios.post("/profile/photo", fd, {
                headers: {
                    Accept: "application/json",
                    "Content-Type": "multipart/form-data",
                },
            });

            syncFromPayload(data);
            setSelectedFile(null);
            setPhotoPreview(null);
            if (fileInputRef.current) {
                fileInputRef.current.value = "";
            }
            notify(data.message || "Profile picture updated!", "success");
        } catch (err) {
            notify(
                err?.response?.data?.message || "Could not upload profile picture.",
                "error",
            );
        } finally {
            setSavingProfile(false);
        }
    };

    const handleProfileSubmit = async (e) => {
        if (e) e.preventDefault();
        setFormErrors({});
        setSavingProfile(true);

        try {
            const fd = new FormData();
            fd.append("given_name", form.given_name || "");
            fd.append("middle_name", form.middle_name || "");
            fd.append("last_name", form.last_name || "");
            if (form.birthdate) fd.append("birthdate", form.birthdate);
            if (form.sex) fd.append("sex", form.sex);
            fd.append("contact_number", form.contact_number || "");
            fd.append("address", form.address || "");
            fd.append("email", form.email || "");

            if (selectedFile) {
                fd.append("profile_photo", selectedFile);
            }

            const { data } = await window.axios.post("/profile/update", fd, {
                headers: {
                    Accept: "application/json",
                    "Content-Type": "multipart/form-data",
                },
            });

            syncFromPayload(data);
            setSelectedFile(null);
            setPhotoPreview(null);
            if (fileInputRef.current) {
                fileInputRef.current.value = "";
            }
            notify(data.message || "Profile and photo saved successfully!", "success");
        } catch (err) {
            const validationErrors = err?.response?.data?.errors || {};
            setFormErrors(validationErrors);
            notify(
                err?.response?.data?.message || "Could not update profile. Please check your inputs.",
                "error",
            );
        } finally {
            setSavingProfile(false);
        }
    };

    const handleRemovePhoto = async () => {
        if (selectedFile) {
            setSelectedFile(null);
            setPhotoPreview(null);
            if (fileInputRef.current) fileInputRef.current.value = "";
            return;
        }

        if (!profileData.user.profile_photo_url) return;

        try {
            setRemovingPhoto(true);
            const { data } = await window.axios.delete("/profile/photo", {
                headers: { Accept: "application/json" },
            });
            syncFromPayload(data);
            notify(data.message || "Profile picture removed.", "success");
        } catch (err) {
            notify(err?.response?.data?.message || "Unable to remove profile picture.", "error");
        } finally {
            setRemovingPhoto(false);
        }
    };

    const handleBusinessFileSelect = (e) => {
        const file = e.target.files?.[0];
        if (!file) return;

        if (file.size > 5 * 1024 * 1024) {
            notify("Please choose a document smaller than 5 MB.", "error");
            return;
        }

        setSelectedBizFile(file);
    };

    const handleBusinessSubmit = async (e) => {
        if (e) e.preventDefault();
        setBizErrors({});
        setSavingBusiness(true);

        try {
            const fd = new FormData();
            fd.append("company_name", bizForm.company_name || "");
            fd.append("tin", bizForm.tin || "");
            fd.append("given_name", bizForm.given_name || "");
            fd.append("last_name", bizForm.last_name || "");
            fd.append("representative_role", bizForm.representative_role || "");
            fd.append("address", bizForm.address || "");

            if (selectedBizFile) {
                fd.append("business_permit", selectedBizFile);
            }

            const { data } = await window.axios.post("/profile/business", fd, {
                headers: {
                    Accept: "application/json",
                    "Content-Type": "multipart/form-data",
                },
            });

            syncFromPayload(data);
            setSelectedBizFile(null);
            if (bizFileInputRef.current) {
                bizFileInputRef.current.value = "";
            }
            notify(data.message || "Business details updated successfully!", "success");
        } catch (err) {
            const validationErrors = err?.response?.data?.errors || {};
            setBizErrors(validationErrors);
            notify(
                err?.response?.data?.message || "Could not update business details. Please check your inputs.",
                "error",
            );
        } finally {
            setSavingBusiness(false);
        }
    };

    const handlePasswordSubmit = async (e) => {
        e.preventDefault();
        setPasswordErrors({});
        setSavingPassword(true);

        try {
            const { data } = await window.axios.put("/profile/password", passwordForm, {
                headers: { Accept: "application/json" },
            });
            setPasswordForm({
                current_password: "",
                password: "",
                password_confirmation: "",
            });
            notify(data.message || "Password updated successfully.", "success");
        } catch (err) {
            const validationErrors = err?.response?.data?.errors || {};
            setPasswordErrors(validationErrors);
            notify(
                err?.response?.data?.message || "Unable to update password. Please verify your current password.",
                "error",
            );
        } finally {
            setSavingPassword(false);
        }
    };

    const displayUser = profileData.user || {};
    const roleId = Number(displayUser.role_id ?? authUser?.role_id ?? 0);
    const isCustomer = roleId === 6 || Boolean(auth.isCustomer);
    const isEmployee = !isCustomer;
    const roleMeta = profileData.role_meta || {};
    // Display Given Name and Last Name only in the user profile as requested
    const fullName =
        [form.given_name || displayUser.given_name, form.last_name || displayUser.last_name]
            .filter(Boolean)
            .join(" ") ||
        displayUser.name ||
        "User";
    const isBusinessCustomer =
        isCustomer &&
        (Boolean(displayUser.is_business_account) || displayUser.account_type === "business");
    const businessName = String(displayUser.company_name || "").trim();
    const primaryDisplayName =
        isBusinessCustomer && businessName ? businessName : fullName;
    const verificationStatus = String(
        displayUser.verification_status || "approved",
    ).toLowerCase();
    const isBizApproved = verificationStatus === "approved";
    const isBizRejected = verificationStatus === "rejected";
    const permitHref = formatStorageUrl(
        displayUser.business_permit_url || displayUser.business_permit_path,
    );
    const initials = getInitials(primaryDisplayName);
    const activeAvatarUrl = photoPreview || displayUser.profile_photo_url || null;

    const inputBaseClass =
        "w-full px-4 py-2.5 rounded-lg border border-[#E2E8F0] bg-[#F4F7FB] text-[#172B4D] placeholder:text-[#64748B] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 focus:border-[#2563EB] transition-all text-sm font-sans";
    const iconInputClass =
        "w-full pl-11 pr-4 py-2.5 rounded-lg border border-[#E2E8F0] bg-[#F4F7FB] text-[#172B4D] placeholder:text-[#64748B] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 focus:border-[#2563EB] transition-all text-sm font-sans";

    return (
        <div className="max-w-6xl mx-auto space-y-6 font-sans text-[#172B4D]">
            {/* Minimalist Page Header Banner */}
            <div className="ct-hero-banner relative overflow-hidden rounded-2xl p-6 sm:p-8 text-white border border-[#1E3A6D]">
                <div className="relative z-10 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div className="space-y-1.5">
                        <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-[#EAF2FF] text-xs font-semibold">
                            <span className="size-2 rounded-full bg-[#16A34A]" />
                            <span>{roleMeta.department || "Account Profile & Preferences"}</span>
                        </div>
                        <h1 className="text-2xl sm:text-[28px] font-bold font-display tracking-tight text-white">
                            My Profile & Account Settings
                        </h1>
                        <p className="text-xs sm:text-sm text-slate-200 max-w-2xl">
                            {roleMeta.description}
                        </p>
                    </div>

                    <div className="hidden sm:flex items-center gap-3 bg-white/10 border border-white/15 px-4 py-2.5 rounded-xl shrink-0">
                        <div className="size-9 rounded-full bg-white p-0.5 flex items-center justify-center overflow-hidden">
                            <img src={logo} alt="Cooling Tower" className="w-full h-full object-contain rounded-full" />
                        </div>
                        <div>
                            <p className="text-xs font-bold font-display text-white leading-none">
                                Cooling Tower
                            </p>
                            <p className="text-[10px] font-semibold uppercase tracking-wider text-[#93C5FD] mt-0.5">
                                {roleMeta.role_label}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            {/* Main 2-Column Layout: Left Profile Display Card + Right Settings Forms */}
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                {/* ──────────────────────────────────────────────────────────────
                    LEFT COLUMN (4 COLS): PROFILE DISPLAY & PHOTO ATTACHMENT
                ────────────────────────────────────────────────────────────── */}
                <div className="lg:col-span-4 space-y-6">
                    <div className="bg-white rounded-xl border border-[#E2E8F0] shadow-xs overflow-hidden">
                        {/* Top Navy Accent Strip */}
                        <div className="h-24 ct-hero-banner relative" />

                        <div className="px-6 pb-6 -mt-12 relative">
                            {/* Profile Picture Avatar + Upload Trigger */}
                            <div className="flex flex-col items-center text-center">
                                <div className="relative group">
                                    <div className="size-24 sm:size-28 rounded-full bg-white p-1.5 shadow-sm ring-2 ring-[#C7DDFD] overflow-hidden flex items-center justify-center">
                                        {activeAvatarUrl ? (
                                            <img
                                                src={activeAvatarUrl}
                                                alt={fullName}
                                                onError={() => {
                                                    setPhotoPreview(null);
                                                    setProfileData((prev) => ({
                                                        ...prev,
                                                        user: { ...prev.user, profile_photo_url: null },
                                                    }));
                                                }}
                                                className="w-full h-full object-cover rounded-full"
                                            />
                                        ) : (
                                            <div className="w-full h-full rounded-full bg-[#2563EB] text-white font-display font-bold text-2xl flex items-center justify-center">
                                                {initials}
                                            </div>
                                        )}
                                    </div>

                                    <button
                                        type="button"
                                        onClick={() => fileInputRef.current?.click()}
                                        title="Attach or change profile picture"
                                        className="absolute bottom-0 right-0 size-9 rounded-full bg-[#2563EB] hover:bg-[#1D4ED8] text-white shadow-sm border-2 border-white flex items-center justify-center transition cursor-pointer"
                                    >
                                        <Camera className="size-4" />
                                    </button>

                                    <input
                                        ref={fileInputRef}
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp,image/jpg"
                                        onChange={handleFileSelect}
                                        className="hidden"
                                    />
                                </div>

                                {/* Name & Role Badge */}
                                <h2 className="mt-3.5 text-xl font-bold font-display text-[#10213F]">
                                    {primaryDisplayName}
                                </h2>

                                {isBusinessCustomer && (
                                    <p className="mt-1 text-xs font-medium text-[#64748B]">
                                        Rep: <span className="font-semibold text-[#172B4D]">{fullName}</span>
                                        {displayUser.representative_role ? ` (${displayUser.representative_role})` : ""}
                                    </p>
                                )}

                                <div className="mt-2 flex items-center justify-center gap-1.5 flex-wrap">
                                    <div className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#EAF2FF] border border-[#C7DDFD] text-[#2563EB] text-xs font-semibold">
                                        {isBusinessCustomer ? (
                                            <Building2 className="size-3.5 text-[#2563EB]" />
                                        ) : (
                                            <span className="size-1.5 rounded-full bg-[#2563EB]" />
                                        )}
                                        <span>
                                            {isBusinessCustomer ? "Business Customer" : roleMeta.role_label}
                                        </span>
                                    </div>

                                    {isBusinessCustomer && (
                                        <span
                                            className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-full border text-[11px] font-semibold ${
                                                isBizApproved
                                                    ? "bg-[#ECFDF5] border-[#BBF7D0] text-[#15803D]"
                                                    : isBizRejected
                                                    ? "bg-[#FEF2F2] border-[#FECACA] text-[#DC2626]"
                                                    : "bg-[#FFFBEB] border-[#FDE68A] text-[#B45309]"
                                            }`}
                                        >
                                            {isBizApproved ? (
                                                <ShieldCheck className="size-3" />
                                            ) : isBizRejected ? (
                                                <AlertTriangle className="size-3" />
                                            ) : (
                                                <Clock className="size-3" />
                                            )}
                                            <span>
                                                {isBizApproved
                                                    ? "Verified"
                                                    : isBizRejected
                                                    ? "Invalid Details"
                                                    : "Pending Review"}
                                            </span>
                                        </span>
                                    )}
                                </div>

                                {/* Profile Photo Attachment Actions */}
                                <div className="mt-4 flex items-center justify-center gap-2 flex-wrap w-full">
                                    <button
                                        type="button"
                                        onClick={() => fileInputRef.current?.click()}
                                        className="px-3.5 py-2 rounded-lg bg-[#F4F7FB] hover:bg-[#EAF2FF] text-[#172B4D] hover:text-[#2563EB] border border-[#E2E8F0] text-xs font-semibold transition flex items-center gap-1.5"
                                    >
                                        <Camera className="size-3.5 text-[#2563EB]" />
                                        <span>{activeAvatarUrl ? "Change Photo" : "Attach Profile Pic"}</span>
                                    </button>

                                    {selectedFile && (
                                        <button
                                            type="button"
                                            disabled={savingProfile}
                                            onClick={handlePhotoUpload}
                                            className="px-3.5 py-2 rounded-lg bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-xs font-semibold shadow-xs transition"
                                        >
                                            {savingProfile ? "Uploading..." : "Save Photo"}
                                        </button>
                                    )}

                                    {(activeAvatarUrl || selectedFile) && (
                                        <button
                                            type="button"
                                            disabled={removingPhoto}
                                            onClick={handleRemovePhoto}
                                            className="px-3 py-2 rounded-lg bg-[#FEF2F2] hover:bg-[#FEE2E2] text-[#DC2626] border border-[#FECACA] text-xs font-semibold transition flex items-center gap-1"
                                        >
                                            <Trash2 className="size-3.5" />
                                            <span>{selectedFile ? "Cancel" : "Remove"}</span>
                                        </button>
                                    )}
                                </div>

                                <p className="mt-2 text-[11px] text-[#64748B]">
                                    Supports JPG, PNG, or WEBP (Max 4 MB)
                                </p>
                            </div>

                            {/* Contact & Identity Summary */}
                            <div className="mt-6 pt-5 border-t border-[#E2E8F0] space-y-3 text-xs">
                                {isBusinessCustomer && (
                                    <div className="flex items-start gap-3">
                                        <div className="size-8 rounded-lg bg-[#EAF2FF] border border-[#C7DDFD] text-[#2563EB] flex items-center justify-center shrink-0">
                                            <Building2 className="size-4" />
                                        </div>
                                        <div className="min-w-0">
                                            <span className="text-[11px] font-semibold text-[#64748B] block">
                                                Company TIN
                                            </span>
                                            <span className="font-mono font-semibold text-[#172B4D]">
                                                {displayUser.tin || "Not provided"}
                                            </span>
                                        </div>
                                    </div>
                                )}

                                <div className="flex items-start gap-3">
                                    <div className="size-8 rounded-lg bg-[#EAF2FF] border border-[#C7DDFD] text-[#2563EB] flex items-center justify-center shrink-0">
                                        <Mail className="size-4" />
                                    </div>
                                    <div className="min-w-0">
                                        <span className="text-[11px] font-semibold text-[#64748B] block">
                                            {isBusinessCustomer ? "Corporate Email" : "Email Address"}
                                        </span>
                                        <span className="font-semibold text-[#172B4D] break-all">
                                            {displayUser.email || "Not set"}
                                        </span>
                                    </div>
                                </div>

                                <div className="flex items-start gap-3">
                                    <div className="size-8 rounded-lg bg-[#EAF2FF] border border-[#C7DDFD] text-[#2563EB] flex items-center justify-center shrink-0">
                                        <Phone className="size-4" />
                                    </div>
                                    <div>
                                        <span className="text-[11px] font-semibold text-[#64748B] block">
                                            Contact Number
                                        </span>
                                        <span className="font-semibold text-[#172B4D]">
                                            {displayUser.contact_number || "Not provided"}
                                        </span>
                                    </div>
                                </div>

                                <div className="flex items-start gap-3">
                                    <div className="size-8 rounded-lg bg-[#EAF2FF] border border-[#C7DDFD] text-[#2563EB] flex items-center justify-center shrink-0">
                                        <MapPin className="size-4" />
                                    </div>
                                    <div>
                                        <span className="text-[11px] font-semibold text-[#64748B] block">
                                            {isBusinessCustomer ? "Business Address" : "Registered Address"}
                                        </span>
                                        <span className="font-semibold text-[#172B4D] leading-snug block">
                                            {displayUser.address || "No address on file"}
                                        </span>
                                    </div>
                                </div>

                                <div className="flex items-start gap-3">
                                    <div
                                        className={`size-8 rounded-lg border flex items-center justify-center shrink-0 ${
                                            isBusinessCustomer
                                                ? isBizApproved
                                                    ? "bg-[#ECFDF5] border-[#BBF7D0] text-[#16A34A]"
                                                    : isBizRejected
                                                    ? "bg-[#FEF2F2] border-[#FECACA] text-[#DC2626]"
                                                    : "bg-[#FFFBEB] border-[#FDE68A] text-[#D97706]"
                                                : "bg-[#ECFDF5] border-[#BBF7D0] text-[#16A34A]"
                                        }`}
                                    >
                                        {isBusinessCustomer && isBizRejected ? (
                                            <AlertTriangle className="size-4" />
                                        ) : isBusinessCustomer && !isBizApproved ? (
                                            <Clock className="size-4" />
                                        ) : (
                                            <CheckCircle2 className="size-4" />
                                        )}
                                    </div>
                                    <div>
                                        <span className="text-[11px] font-semibold text-[#64748B] block">
                                            Account Status
                                        </span>
                                        <span
                                            className={`font-semibold ${
                                                isBusinessCustomer
                                                    ? isBizApproved
                                                        ? "text-[#15803D]"
                                                        : isBizRejected
                                                        ? "text-[#DC2626]"
                                                        : "text-[#B45309]"
                                                    : "text-[#15803D]"
                                            }`}
                                        >
                                            {isBusinessCustomer
                                                ? isBizApproved
                                                    ? `Verified Business${displayUser.verified_at ? ` (${displayUser.verified_at})` : ""}`
                                                    : isBizRejected
                                                    ? "Action Required (Invalid Details)"
                                                    : "Pending Verification"
                                                : `Active & Verified (${displayUser.sex || "Standard"})`}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            {/* Role-Specific Highlights */}
                            {profileData.highlights?.length > 0 && (
                                <div className="mt-6 pt-5 border-t border-[#E2E8F0]">
                                    <p className="text-[11px] font-semibold uppercase tracking-wider text-[#64748B] mb-3 flex items-center gap-1.5">
                                        <Sparkles className="size-3.5 text-[#2563EB]" />
                                        <span>Role Activity Snapshot</span>
                                    </p>
                                    <div className="grid grid-cols-3 gap-2 text-center">
                                        {profileData.highlights.map((item, idx) => (
                                            <div
                                                key={idx}
                                                className="p-2.5 rounded-xl bg-[#F4F7FB] border border-[#E2E8F0]"
                                            >
                                                <div className="text-base font-bold font-display text-[#10213F]">
                                                    {item.value}
                                                </div>
                                                <div className="text-[10px] font-medium text-[#64748B] leading-tight mt-0.5">
                                                    {item.label}
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {/* ──────────────────────────────────────────────────────────────
                    RIGHT COLUMN (8 COLS): PROFILE SETTINGS & PASSWORD SECURITY
                ────────────────────────────────────────────────────────────── */}
                <div className="lg:col-span-8 space-y-6">
                    {/* CARD 0: BUSINESS DETAILS (BUSINESS / CORPORATE CUSTOMERS ONLY) */}
                    {isBusinessCustomer && (
                        <div className="bg-white rounded-xl p-6 sm:p-8 border border-[#E2E8F0] shadow-xs space-y-5">
                            <div className="pb-4 border-b border-[#E2E8F0] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <div className="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-[#2563EB] bg-[#EAF2FF] border border-[#C7DDFD] px-3 py-1 rounded-full mb-2">
                                        <Building2 className="size-3.5 text-[#2563EB]" />
                                        <span>Business Account</span>
                                    </div>
                                    <h3 className="text-xl font-bold font-display text-[#10213F]">
                                        Business Details
                                    </h3>
                                    <p className="text-xs text-[#64748B] mt-0.5">
                                        Registered company credentials and corporate verification status.
                                    </p>
                                </div>

                                <span
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs font-semibold self-start sm:self-center shrink-0 ${
                                        isBizApproved
                                            ? "bg-[#ECFDF5] border-[#BBF7D0] text-[#15803D]"
                                            : isBizRejected
                                            ? "bg-[#FEF2F2] border-[#FECACA] text-[#DC2626]"
                                            : "bg-[#FFFBEB] border-[#FDE68A] text-[#B45309]"
                                    }`}
                                >
                                    {isBizApproved ? (
                                        <ShieldCheck className="size-3.5" />
                                    ) : isBizRejected ? (
                                        <AlertTriangle className="size-3.5" />
                                    ) : (
                                        <Clock className="size-3.5" />
                                    )}
                                    <span>
                                        {isBizApproved
                                            ? "Verified Business"
                                            : isBizRejected
                                            ? "Marked Invalid"
                                            : "Pending Verification"}
                                    </span>
                                </span>
                            </div>

                            {isBizRejected && displayUser.verification_rejection_reason && (
                                <div className="p-3.5 rounded-lg bg-[#FEF2F2] border border-[#FECACA] text-xs text-[#991B1B] flex items-start gap-2.5">
                                    <AlertTriangle className="size-4 text-[#DC2626] shrink-0 mt-0.5" />
                                    <div>
                                        <span className="font-semibold block">Verification Note</span>
                                        <p className="text-[#DC2626] mt-0.5">
                                            {displayUser.verification_rejection_reason}
                                        </p>
                                    </div>
                                </div>
                            )}

                            <form onSubmit={handleBusinessSubmit} className="space-y-4">
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div className="space-y-1.5">
                                        <label
                                            className="text-xs font-semibold text-slate-700"
                                            htmlFor="biz_company_name"
                                        >
                                            Company / Business Name
                                        </label>
                                        <input
                                            id="biz_company_name"
                                            type="text"
                                            required
                                            value={bizForm.company_name}
                                            onChange={(e) =>
                                                setBizForm({ ...bizForm, company_name: e.target.value })
                                            }
                                            placeholder="Enter registered company name"
                                            className={inputBaseClass}
                                        />
                                        {bizErrors.company_name && (
                                            <p className="text-xs text-red-600">{bizErrors.company_name[0]}</p>
                                        )}
                                    </div>

                                    <div className="space-y-1.5">
                                        <label
                                            className="text-xs font-semibold text-slate-700"
                                            htmlFor="biz_tin"
                                        >
                                            Tax Identification Number (TIN)
                                        </label>
                                        <input
                                            id="biz_tin"
                                            type="text"
                                            required
                                            value={bizForm.tin}
                                            onChange={(e) =>
                                                setBizForm({ ...bizForm, tin: e.target.value })
                                            }
                                            placeholder="XXX-XXX-XXX or XXX-XXX-XXX-XXX"
                                            className={`${inputBaseClass} font-mono`}
                                        />
                                        {bizErrors.tin && (
                                            <p className="text-xs text-red-600">{bizErrors.tin[0]}</p>
                                        )}
                                    </div>

                                    <div className="space-y-1.5">
                                        <label className="text-xs font-semibold text-slate-700">
                                            Authorized Representative
                                        </label>
                                        <div className="grid grid-cols-2 gap-2">
                                            <input
                                                id="biz_given_name"
                                                type="text"
                                                required
                                                value={bizForm.given_name}
                                                onChange={(e) =>
                                                    setBizForm({ ...bizForm, given_name: e.target.value })
                                                }
                                                placeholder="Given Name"
                                                className={inputBaseClass}
                                            />
                                            <input
                                                id="biz_last_name"
                                                type="text"
                                                required
                                                value={bizForm.last_name}
                                                onChange={(e) =>
                                                    setBizForm({ ...bizForm, last_name: e.target.value })
                                                }
                                                placeholder="Last Name"
                                                className={inputBaseClass}
                                            />
                                        </div>
                                        {(bizErrors.given_name || bizErrors.last_name) && (
                                            <p className="text-xs text-red-600">
                                                {bizErrors.given_name?.[0] || bizErrors.last_name?.[0]}
                                            </p>
                                        )}
                                    </div>

                                    <div className="space-y-1.5">
                                        <label
                                            className="text-xs font-semibold text-slate-700"
                                            htmlFor="biz_rep_role"
                                        >
                                            Representative Role / Position
                                        </label>
                                        <div className="relative">
                                            <Briefcase className="absolute left-3.5 top-1/2 -translate-y-1/2 size-4 text-slate-400 pointer-events-none" />
                                            <input
                                                id="biz_rep_role"
                                                type="text"
                                                required
                                                value={bizForm.representative_role}
                                                onChange={(e) =>
                                                    setBizForm({
                                                        ...bizForm,
                                                        representative_role: e.target.value,
                                                    })
                                                }
                                                placeholder="e.g., Operations Manager, Owner"
                                                className={iconInputClass}
                                            />
                                        </div>
                                        {bizErrors.representative_role && (
                                            <p className="text-xs text-red-600">
                                                {bizErrors.representative_role[0]}
                                            </p>
                                        )}
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <label
                                        className="text-xs font-semibold text-slate-700"
                                        htmlFor="biz_address"
                                    >
                                        Registered Business Address
                                    </label>
                                    <GeospatialAddressAutocomplete
                                        id="biz_address"
                                        value={bizForm.address}
                                        allowOutsideSave={true}
                                        isEmployee={false}
                                        showAlerts={false}
                                        showNotice={false}
                                        placeholder="Search street, barangay, or city..."
                                        onChange={(val) => setBizForm({ ...bizForm, address: val })}
                                        error={bizErrors.address ? bizErrors.address[0] : ""}
                                    />
                                </div>

                                <div className="p-3.5 rounded-lg bg-[#F4F7FB] border border-[#E2E8F0] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div className="min-w-0">
                                        <span className="text-[11px] font-semibold uppercase tracking-wider text-[#64748B] block">
                                            Business Proof (DTI / SEC / Mayor&apos;s Permit)
                                        </span>
                                        <span className="text-xs font-medium text-[#172B4D] mt-0.5 block truncate">
                                            {selectedBizFile
                                                ? `Selected: ${selectedBizFile.name}`
                                                : permitHref
                                                ? "Submitted registration document on file"
                                                : "No document uploaded"}
                                        </span>
                                        {bizErrors.business_permit && (
                                            <p className="text-xs text-red-600 mt-1">
                                                {bizErrors.business_permit[0]}
                                            </p>
                                        )}
                                    </div>

                                    <div className="flex items-center gap-2 flex-wrap shrink-0">
                                        {permitHref && (
                                            <a
                                                href={permitHref}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-[#EAF2FF] hover:bg-[#DBEAFE] border border-[#C7DDFD] text-[#1D4ED8] text-xs font-semibold transition"
                                            >
                                                <FileText className="size-3.5" />
                                                <span>View Proof</span>
                                                <ExternalLink className="size-3" />
                                            </a>
                                        )}

                                        <input
                                            ref={bizFileInputRef}
                                            type="file"
                                            accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                                            onChange={handleBusinessFileSelect}
                                            className="hidden"
                                        />

                                        <button
                                            type="button"
                                            onClick={() => bizFileInputRef.current?.click()}
                                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-white hover:bg-[#EAF2FF] border border-[#E2E8F0] hover:border-[#C7DDFD] text-[#172B4D] hover:text-[#2563EB] text-xs font-semibold transition cursor-pointer"
                                        >
                                            <Upload className="size-3.5 text-[#2563EB]" />
                                            <span>Update</span>
                                        </button>

                                        {selectedBizFile && (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setSelectedBizFile(null);
                                                    if (bizFileInputRef.current) {
                                                        bizFileInputRef.current.value = "";
                                                    }
                                                }}
                                                className="inline-flex items-center gap-1 px-2.5 py-2 rounded-lg bg-[#FEF2F2] hover:bg-[#FEE2E2] border border-[#FECACA] text-[#DC2626] text-xs font-semibold transition cursor-pointer"
                                            >
                                                Cancel
                                            </button>
                                        )}
                                    </div>
                                </div>

                                <div className="pt-2 flex items-center justify-end gap-3">
                                    <button
                                        type="submit"
                                        disabled={savingBusiness}
                                        className="px-6 py-2.5 rounded-lg bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-sm font-semibold shadow-xs transition disabled:opacity-60 cursor-pointer"
                                    >
                                        {savingBusiness ? "Saving Changes..." : "Save Changes"}
                                    </button>
                                </div>
                            </form>
                        </div>
                    )}

                    {/* CARD 1: PERSONAL INFORMATION & CONTACT SETTINGS */}
                    <div className="bg-white rounded-xl p-6 sm:p-8 border border-[#E2E8F0] shadow-xs">
                        <div className="mb-6 pb-4 border-b border-[#E2E8F0] flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <div className="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-[#2563EB] bg-[#EAF2FF] border border-[#C7DDFD] px-3 py-1 rounded-full mb-2">
                                    <UserIcon className="size-3.5 text-[#2563EB]" />
                                    <span>Profile Details</span>
                                </div>
                                <h3 className="text-xl font-bold font-display text-[#10213F]">
                                    {isBusinessCustomer
                                        ? "Representative & Contact Information"
                                        : "Personal & Contact Information"}
                                </h3>
                                <p className="text-xs text-[#64748B] mt-0.5">
                                    {isBusinessCustomer
                                        ? "Keep your representative name, contact number, and service address up to date."
                                        : "Keep your name, contact number, and service address up to date."}
                                </p>
                            </div>
                            {loading && (
                                <span className="text-xs font-semibold text-[#2563EB]">
                                    Syncing profile...
                                </span>
                            )}
                        </div>

                        <form onSubmit={handleProfileSubmit} className="space-y-4">
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <div className="space-y-1.5">
                                    <label className="text-xs font-semibold text-slate-700" htmlFor="prof_given_name">
                                        Given Name
                                    </label>
                                    <input
                                        id="prof_given_name"
                                        type="text"
                                        required
                                        value={form.given_name}
                                        onChange={(e) => setForm({ ...form, given_name: e.target.value })}
                                        placeholder="First Name"
                                        className={inputBaseClass}
                                    />
                                    {formErrors.given_name && (
                                        <p className="text-xs text-red-600">{formErrors.given_name[0]}</p>
                                    )}
                                </div>

                                <div className="space-y-1.5">
                                    <label className="text-xs font-semibold text-slate-700" htmlFor="prof_middle_name">
                                        Middle Name <span className="text-slate-400 font-normal">(Optional)</span>
                                    </label>
                                    <input
                                        id="prof_middle_name"
                                        type="text"
                                        value={form.middle_name}
                                        onChange={(e) => setForm({ ...form, middle_name: e.target.value })}
                                        placeholder="Middle Name"
                                        className={inputBaseClass}
                                    />
                                    {formErrors.middle_name && (
                                        <p className="text-xs text-red-600">{formErrors.middle_name[0]}</p>
                                    )}
                                </div>

                                <div className="space-y-1.5">
                                    <label className="text-xs font-semibold text-slate-700" htmlFor="prof_last_name">
                                        Last Name
                                    </label>
                                    <input
                                        id="prof_last_name"
                                        type="text"
                                        required
                                        value={form.last_name}
                                        onChange={(e) => setForm({ ...form, last_name: e.target.value })}
                                        placeholder="Last Name"
                                        className={inputBaseClass}
                                    />
                                    {formErrors.last_name && (
                                        <p className="text-xs text-red-600">{formErrors.last_name[0]}</p>
                                    )}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div className="space-y-1.5">
                                    <label className="text-xs font-semibold text-slate-700" htmlFor="prof_email">
                                        Email Address
                                    </label>
                                    <div className="relative">
                                        <Mail className="absolute left-3.5 top-1/2 -translate-y-1/2 size-4 text-slate-400 pointer-events-none" />
                                        <input
                                            id="prof_email"
                                            type="email"
                                            required
                                            value={form.email}
                                            onChange={(e) => setForm({ ...form, email: e.target.value })}
                                            placeholder="name@example.com"
                                            className={iconInputClass}
                                        />
                                    </div>
                                    {formErrors.email && (
                                        <p className="text-xs text-red-600">{formErrors.email[0]}</p>
                                    )}
                                </div>

                                <div className="space-y-1.5">
                                    <label className="text-xs font-semibold text-slate-700" htmlFor="prof_contact">
                                        Contact Number
                                    </label>
                                    <div className="relative">
                                        <Phone className="absolute left-3.5 top-1/2 -translate-y-1/2 size-4 text-slate-400 pointer-events-none" />
                                        <input
                                            id="prof_contact"
                                            type="tel"
                                            value={form.contact_number}
                                            onChange={(e) => setForm({ ...form, contact_number: e.target.value })}
                                            placeholder="+63 917 000 0000"
                                            className={iconInputClass}
                                        />
                                    </div>
                                    {formErrors.contact_number && (
                                        <p className="text-xs text-red-600">{formErrors.contact_number[0]}</p>
                                    )}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div className="space-y-1.5">
                                    <label className="text-xs font-semibold text-slate-700" htmlFor="prof_birthdate">
                                        Birthdate
                                    </label>
                                    <div className="relative">
                                        <Calendar className="absolute left-3.5 top-1/2 -translate-y-1/2 size-4 text-slate-400 pointer-events-none" />
                                        <input
                                            id="prof_birthdate"
                                            type="date"
                                            value={form.birthdate}
                                            onChange={(e) => setForm({ ...form, birthdate: e.target.value })}
                                            className={iconInputClass}
                                        />
                                    </div>
                                    {formErrors.birthdate && (
                                        <p className="text-xs text-red-600">{formErrors.birthdate[0]}</p>
                                    )}
                                </div>

                                <div className="space-y-1.5">
                                    <label className="text-xs font-semibold text-slate-700" htmlFor="prof_sex">
                                        Sex
                                    </label>
                                    <select
                                        id="prof_sex"
                                        value={form.sex}
                                        onChange={(e) => setForm({ ...form, sex: e.target.value })}
                                        className={inputBaseClass}
                                    >
                                        <option value="Male">Male</option>
                                        <option value="Female">Female</option>
                                    </select>
                                    {formErrors.sex && (
                                        <p className="text-xs text-red-600">{formErrors.sex[0]}</p>
                                    )}
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-slate-700" htmlFor="prof_address">
                                    Address
                                </label>
                                <GeospatialAddressAutocomplete
                                    id="prof_address"
                                    value={form.address}
                                    allowOutsideSave={true}
                                    isEmployee={isEmployee}
                                    showAlerts={false}
                                    showNotice={false}
                                    placeholder={
                                        isCustomer
                                            ? "Search street, barangay, or city (e.g., Brgy. Canelar, Zamboanga City)..."
                                            : "Enter address (e.g., street, barangay, city)..."
                                    }
                                    onChange={(val) => setForm({ ...form, address: val })}
                                    error={formErrors.address ? formErrors.address[0] : ""}
                                />
                            </div>

                            <div className="pt-3 flex items-center justify-end gap-3">
                                <button
                                    type="submit"
                                    disabled={savingProfile}
                                    className="px-6 py-2.5 rounded-lg bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-sm font-semibold shadow-xs transition disabled:opacity-60"
                                >
                                    {savingProfile ? "Saving Changes..." : "Save Profile Changes"}
                                </button>
                            </div>
                        </form>
                    </div>

                    {/* CARD 1B: TECHNICIAN FORECASTING CERTIFICATE STATUS (TECHNICIANS & HEAD TECHNICIANS) */}
                    {(Number(displayUser.role_id) === 5 ||
                        Number(displayUser.role_id) === 7) && (
                        <div className="bg-white rounded-xl p-6 sm:p-8 border border-[#E2E8F0] shadow-xs space-y-5">
                            <div className="pb-4 border-b border-[#E2E8F0] flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div>
                                    <div className="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-[#2563EB] bg-[#EAF2FF] border border-[#C7DDFD] px-3 py-1 rounded-full mb-2">
                                        <ShieldCheck className="size-3.5 text-[#2563EB]" />
                                        <span>Forecasting Certificate Status (1-Week Alert Window)</span>
                                    </div>
                                    <h3 className="text-xl font-bold font-display text-[#10213F]">
                                        My HVAC & Safety Certifications
                                    </h3>
                                    <p className="text-xs text-[#64748B] mt-0.5">
                                        Forecasting triggers a reminder <strong>1 week (7 days) before expiration</strong>. Once triggered, submit your renewed certificate <strong>once (1/1)</strong> in the <strong>Certificate Monitoring</strong> tab for Manager verification and expiration countdown reset.
                                    </p>
                                </div>
                                <span className="px-3 py-1.5 rounded-lg bg-[#EAF2FF] border border-[#C7DDFD] text-[#2563EB] text-[11px] font-semibold self-start sm:self-center">
                                    1-Week Alert • 1x Submission • Manager Verifies
                                </span>
                            </div>

                            {(!profileData.certifications || profileData.certifications.length === 0) ? (
                                <div className="py-8 text-center rounded-xl bg-[#F4F7FB] border border-dashed border-[#E2E8F0] text-xs text-[#64748B]">
                                    No certification records found yet. Your Manager will register and renew your trade licenses here.
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    {profileData.certifications.map((cert) => {
                                        const isUrgent = ["Expired", "Critical", "Expiring Soon"].includes(cert.status);
                                        return (
                                            <div
                                                key={cert.certification_id}
                                                className={`p-4 rounded-xl border transition flex flex-col sm:flex-row sm:items-center justify-between gap-3 ${
                                                    isUrgent
                                                        ? "bg-[#FFFBEB] border-[#FDE68A]"
                                                        : "bg-[#F4F7FB] border-[#E2E8F0]"
                                                }`}
                                            >
                                                <div className="space-y-1">
                                                    <div className="flex items-center gap-2 flex-wrap">
                                                        <h4 className="text-sm font-semibold text-[#10213F]">
                                                            {cert.certification_name}
                                                        </h4>
                                                        <span
                                                            className={`px-2.5 py-0.5 rounded-full text-[10px] font-semibold uppercase ${
                                                                cert.status === "Expired" || cert.status === "Critical"
                                                                    ? "bg-[#FEF2F2] text-[#DC2626] border border-[#FECACA]"
                                                                    : cert.status === "Expiring Soon"
                                                                    ? "bg-[#FFFBEB] text-[#B45309] border border-[#FDE68A]"
                                                                    : cert.status === "Renewal Submitted"
                                                                    ? "bg-[#EAF2FF] text-[#2563EB] border border-[#C7DDFD]"
                                                                    : "bg-[#ECFDF5] text-[#15803D] border border-[#BBF7D0]"
                                                            }`}
                                                        >
                                                            {cert.status}
                                                        </span>
                                                    </div>
                                                    <p className="text-xs text-[#64748B]">
                                                        Issuer: <strong>{cert.issuing_body}</strong> &bull; Cert #:{" "}
                                                        <strong>{cert.certificate_number || "On File"}</strong> &bull; Valid:{" "}
                                                        {cert.issued_date} to <strong>{cert.expiry_date}</strong>
                                                    </p>
                                                    <p className="text-[11px] text-[#172B4D] bg-white px-3 py-1.5 rounded-lg border border-[#E2E8F0]">
                                                        {cert.action_notice}
                                                    </p>
                                                </div>

                                                <div className="text-left sm:text-right shrink-0">
                                                    <span className="text-xs font-bold text-[#10213F] block">
                                                        Expires: {cert.expiry_date}
                                                    </span>
                                                    <span
                                                        className={`text-[11px] font-semibold block ${
                                                            cert.days_until_expiry < 0
                                                                ? "text-[#DC2626]"
                                                                : isUrgent
                                                                ? "text-[#B45309]"
                                                                : "text-[#15803D]"
                                                        }`}
                                                    >
                                                        {cert.days_until_expiry < 0
                                                            ? `${Math.abs(cert.days_until_expiry)} days expired`
                                                            : `${cert.days_until_expiry} days remaining`}
                                                    </span>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    )}

                    {/* CARD 2: PASSWORD & ACCOUNT SECURITY */}
                    <div className="bg-white rounded-xl p-6 sm:p-8 border border-[#E2E8F0] shadow-xs">
                        <div className="mb-6 pb-4 border-b border-[#E2E8F0]">
                            <div className="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-[#2563EB] bg-[#EAF2FF] border border-[#C7DDFD] px-3 py-1 rounded-full mb-2">
                                <ShieldCheck className="size-3.5 text-[#2563EB]" />
                                <span>Password & Security</span>
                            </div>
                            <h3 className="text-xl font-bold font-display text-[#10213F]">
                                Update Account Password
                            </h3>
                            <p className="text-xs text-[#64748B] mt-0.5">
                                Use a strong password with at least 8 characters to keep your {roleMeta.role_label} account secure.
                            </p>
                        </div>

                        <form onSubmit={handlePasswordSubmit} className="space-y-4">
                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-[#172B4D]" htmlFor="curr_password">
                                    Current Password
                                </label>
                                <div className="relative">
                                    <Lock className="absolute left-3.5 top-1/2 -translate-y-1/2 size-4 text-[#64748B] pointer-events-none" />
                                    <input
                                        id="curr_password"
                                        type={showPasswords ? "text" : "password"}
                                        required
                                        value={passwordForm.current_password}
                                        onChange={(e) =>
                                            setPasswordForm({ ...passwordForm, current_password: e.target.value })
                                        }
                                        placeholder="Enter current password"
                                        className="w-full pl-11 pr-11 py-2.5 rounded-lg border border-[#E2E8F0] bg-[#F4F7FB] text-[#172B4D] placeholder:text-[#64748B] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 focus:border-[#2563EB] transition-all text-sm"
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowPasswords(!showPasswords)}
                                        className="absolute right-3.5 top-1/2 -translate-y-1/2 text-[#64748B] hover:text-[#172B4D]"
                                        tabIndex={-1}
                                    >
                                        {showPasswords ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                                    </button>
                                </div>
                                {passwordErrors.current_password && (
                                    <p className="text-xs text-[#DC2626]">{passwordErrors.current_password[0]}</p>
                                )}
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div className="space-y-1.5">
                                    <label className="text-xs font-semibold text-[#172B4D]" htmlFor="new_password">
                                        New Password
                                    </label>
                                    <div className="relative">
                                        <Lock className="absolute left-3.5 top-1/2 -translate-y-1/2 size-4 text-[#64748B] pointer-events-none" />
                                        <input
                                            id="new_password"
                                            type={showPasswords ? "text" : "password"}
                                            required
                                            value={passwordForm.password}
                                            onChange={(e) =>
                                                setPasswordForm({ ...passwordForm, password: e.target.value })
                                            }
                                            placeholder="New password"
                                            className="w-full pl-11 pr-11 py-2.5 rounded-lg border border-[#E2E8F0] bg-[#F4F7FB] text-[#172B4D] placeholder:text-[#64748B] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 focus:border-[#2563EB] transition-all text-sm"
                                        />
                                    </div>
                                    {passwordErrors.password && (
                                        <p className="text-xs text-[#DC2626]">{passwordErrors.password[0]}</p>
                                    )}
                                </div>

                                <div className="space-y-1.5">
                                    <label className="text-xs font-semibold text-[#172B4D]" htmlFor="conf_password">
                                        Confirm New Password
                                    </label>
                                    <div className="relative">
                                        <ShieldCheck className="absolute left-3.5 top-1/2 -translate-y-1/2 size-4 text-[#64748B] pointer-events-none" />
                                        <input
                                            id="conf_password"
                                            type={showPasswords ? "text" : "password"}
                                            required
                                            value={passwordForm.password_confirmation}
                                            onChange={(e) =>
                                                setPasswordForm({
                                                    ...passwordForm,
                                                    password_confirmation: e.target.value,
                                                })
                                            }
                                            placeholder="Confirm new password"
                                            className="w-full pl-11 pr-11 py-2.5 rounded-lg border border-[#E2E8F0] bg-[#F4F7FB] text-[#172B4D] placeholder:text-[#64748B] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 focus:border-[#2563EB] transition-all text-sm"
                                        />
                                    </div>
                                    {passwordErrors.password_confirmation && (
                                        <p className="text-xs text-[#DC2626]">
                                            {passwordErrors.password_confirmation[0]}
                                        </p>
                                    )}
                                </div>
                            </div>

                            <div className="pt-3 flex items-center justify-end">
                                <button
                                    type="submit"
                                    disabled={savingPassword}
                                    className="px-6 py-2.5 rounded-lg bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-sm font-semibold shadow-xs transition disabled:opacity-60"
                                >
                                    {savingPassword ? "Updating Password..." : "Update Password"}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    );
}
