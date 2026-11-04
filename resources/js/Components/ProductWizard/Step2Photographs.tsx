import React, { useState, useRef } from 'react';
import { router } from '@inertiajs/react';

export interface ProductPhoto {
    id: number;
    image_path: string;
    url: string;
    alt_text: string;
    display_order: number;
    is_primary: boolean;
    source?: 'device' | 'url' | 'unknown';
    source_url?: string | null;
}

interface Step2PhotographsProps {
    productSlug: string;
    photos: ProductPhoto[];
    errors: Record<string, string>;
}

export default function Step2Photographs({
    productSlug,
    photos,
    errors,
}: Step2PhotographsProps) {
    const [uploading, setUploading] = useState(false);
    const [uploadError, setUploadError] = useState<string | null>(null);
    const [localAltTexts, setLocalAltTexts] = useState<Record<number, string>>(
        photos.reduce((acc, p) => ({ ...acc, [p.id]: p.alt_text }), {})
    );

    // Sync newly uploaded photos into local alt text map
    React.useEffect(() => {
        setLocalAltTexts((prev) => {
            const next = { ...prev };
            photos.forEach((p) => {
                if (!(p.id in next)) {
                    next[p.id] = p.alt_text || '';
                }
            });
            return next;
        });
    }, [photos]);
    const [savingAltId, setSavingAltId] = useState<number | null>(null);
    const [deletingId, setDeletingId] = useState<number | null>(null);
    const fileInputRef = useRef<HTMLInputElement>(null);

    // URL Import State
    const [uploadMode, setUploadMode] = useState<'device' | 'url'>('device');
    const [imageUrl, setImageUrl] = useState('');
    const [importingUrl, setImportingUrl] = useState(false);
    const [urlError, setUrlError] = useState<string | null>(null);
    const [urlSuccess, setUrlSuccess] = useState<string | null>(null);

    const isMaxReached = photos.length >= 8;

    const handleImportFromUrl = (e: React.FormEvent) => {
        e.preventDefault();
        setUrlError(null);
        setUrlSuccess(null);

        const trimmed = imageUrl.trim();
        if (!trimmed) {
            setUrlError('Please paste a direct HTTPS image URL to import.');
            return;
        }

        if (!trimmed.toLowerCase().startsWith('https://')) {
            setUrlError('Only secure HTTPS URLs are permitted (e.g. https://example.com/images/laptop.webp).');
            return;
        }

        if (photos.length >= 8) {
            setUrlError('Maximum photo limit of 8 reached (DEC-P2-10). You cannot import additional photographs.');
            return;
        }

        setImportingUrl(true);
        router.post(
            `/admin/products/${productSlug}/images/import-url`,
            { url: trimmed },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setImportingUrl(false);
                    setImageUrl('');
                    setUrlSuccess('Photograph successfully imported and saved to product draft.');
                },
                onError: (errs) => {
                    setImportingUrl(false);
                    const firstErr = Object.values(errs)[0];
                    if (firstErr) {
                        setUrlError(firstErr);
                    }
                },
            }
        );
    };

    const handleFiles = (files: FileList | null) => {
        if (!files || files.length === 0) return;
        setUploadError(null);

        const availableSlots = 8 - photos.length;
        if (files.length > availableSlots) {
            setUploadError(`DEC-P2-10 violation: You can only upload ${availableSlots} more photo(s). Maximum is 8.`);
            return;
        }

        // Validate each file
        const validFiles: File[] = [];
        for (let i = 0; i < files.length; i++) {
            const f = files[i];
            const ext = f.name.split('.').pop()?.toLowerCase();
            if (!['jpg', 'jpeg', 'png', 'webp'].includes(ext || '')) {
                setUploadError(`File '${f.name}' is not an approved image format (JPG, PNG, WebP).`);
                return;
            }
            if (f.size > 5 * 1024 * 1024) {
                setUploadError(`File '${f.name}' exceeds the maximum allowed size of 5MB.`);
                return;
            }
            validFiles.push(f);
        }

        const formData = new FormData();
        validFiles.forEach((file) => {
            formData.append('images[]', file);
        });

        setUploading(true);
        router.post(`/admin/products/${productSlug}/images`, formData, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setUploading(false);
                if (fileInputRef.current) fileInputRef.current.value = '';
            },
            onError: (errs) => {
                setUploading(false);
                const firstErr = Object.values(errs)[0];
                if (firstErr) setUploadError(firstErr);
            },
        });
    };

    const handleSetPrimary = (photoId: number) => {
        router.patch(
            `/admin/products/${productSlug}/images/${photoId}/primary`,
            {},
            { preserveScroll: true }
        );
    };

    const handleMove = (index: number, direction: 'left' | 'right') => {
        const targetIndex = direction === 'left' ? index - 1 : index + 1;
        if (targetIndex < 0 || targetIndex >= photos.length) return;

        const newOrder = [...photos];
        const [movedItem] = newOrder.splice(index, 1);
        newOrder.splice(targetIndex, 0, movedItem);

        const image_ids = newOrder.map((p) => p.id);
        router.patch(
            `/admin/products/${productSlug}/images/reorder`,
            { image_ids },
            { preserveScroll: true }
        );
    };

    const handleSaveAltText = (photoId: number) => {
        const alt = localAltTexts[photoId] ?? '';
        setSavingAltId(photoId);
        router.patch(
            `/admin/products/${productSlug}/images/${photoId}`,
            { alt_text: alt },
            {
                preserveScroll: true,
                onFinish: () => setSavingAltId(null),
            }
        );
    };

    const handleDelete = (photoId: number) => {
        if (!confirm('Are you sure you want to delete this photograph?')) return;

        setDeletingId(photoId);
        router.delete(`/admin/products/${productSlug}/images/${photoId}`, {
            preserveScroll: true,
            onFinish: () => setDeletingId(null),
        });
    };

    return (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-5)' }}>
            <div
                style={{
                    backgroundColor: 'var(--color-surface)',
                    border: '1px solid var(--color-border)',
                    borderRadius: 'var(--radius-md)',
                    padding: 'var(--space-6)',
                }}
            >
                <div
                    style={{
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'space-between',
                        flexWrap: 'wrap',
                        gap: 'var(--space-2)',
                        marginBottom: 'var(--space-1)',
                    }}
                >
                    <h3
                        style={{
                            fontSize: 'var(--font-size-lg)',
                            fontWeight: 700,
                            color: 'var(--color-navy)',
                        }}
                    >
                        Step 2: Product Photographs (DEC-P2-10)
                    </h3>
                    <span
                        style={{
                            fontSize: 'var(--font-size-xs)',
                            fontWeight: 600,
                            padding: '4px 10px',
                            borderRadius: 'var(--radius-sm)',
                            backgroundColor: photos.length === 8 ? '#FEF3C7' : 'var(--color-surface-alt)',
                            color: photos.length === 8 ? '#92400E' : 'var(--color-ink)',
                            border: '1px solid var(--color-border)',
                        }}
                    >
                        {photos.length} / 8 photographs uploaded
                    </span>
                </div>
                <p
                    style={{
                        fontSize: 'var(--font-size-sm)',
                        color: 'var(--color-muted)',
                        marginBottom: 'var(--space-4)',
                    }}
                >
                    Complies with approved DEC-P2-10 policy: Maximum 8 photos, max 5MB each, JPG/PNG/WebP formats, exactly one primary photo, and descriptive alt text for accessibility and publication checklist.
                </p>

                {/* Method Selector: Device Upload vs URL Import */}
                <div
                    style={{
                        display: 'grid',
                        gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 240px), 1fr))',
                        gap: 'var(--space-3)',
                        marginBottom: 'var(--space-5)',
                    }}
                >
                    <button
                        type="button"
                        onClick={() => {
                            setUploadMode('device');
                            setUrlError(null);
                            setUrlSuccess(null);
                        }}
                        style={{
                            padding: 'var(--space-4)',
                            borderRadius: 'var(--radius-sm)',
                            border: uploadMode === 'device' ? '2px solid var(--color-blue)' : '1px solid var(--color-border)',
                            backgroundColor: uploadMode === 'device' ? 'var(--color-surface)' : 'var(--color-surface-alt)',
                            textAlign: 'center',
                            cursor: 'pointer',
                            display: 'flex',
                            flexDirection: 'column',
                            alignItems: 'center',
                            gap: 'var(--space-1)',
                            minHeight: 'var(--touch-target-min)',
                            boxShadow: uploadMode === 'device' ? '0 2px 8px rgba(7, 55, 166, 0.1)' : 'none',
                        }}
                    >
                        <span style={{ fontSize: '24px' }}>⭱</span>
                        <span style={{ fontWeight: 700, fontSize: 'var(--font-size-sm)', color: uploadMode === 'device' ? 'var(--color-blue)' : 'var(--color-ink)' }}>
                            Upload from Device
                        </span>
                        <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                            Choose images stored on a phone, laptop or computer
                        </span>
                    </button>

                    <button
                        type="button"
                        onClick={() => {
                            setUploadMode('url');
                            setUploadError(null);
                        }}
                        style={{
                            padding: 'var(--space-4)',
                            borderRadius: 'var(--radius-sm)',
                            border: uploadMode === 'url' ? '2px solid var(--color-blue)' : '1px solid var(--color-border)',
                            backgroundColor: uploadMode === 'url' ? 'var(--color-surface)' : 'var(--color-surface-alt)',
                            textAlign: 'center',
                            cursor: 'pointer',
                            display: 'flex',
                            flexDirection: 'column',
                            alignItems: 'center',
                            gap: 'var(--space-1)',
                            minHeight: 'var(--touch-target-min)',
                            boxShadow: uploadMode === 'url' ? '0 2px 8px rgba(7, 55, 166, 0.1)' : 'none',
                        }}
                    >
                        <span style={{ fontSize: '24px' }}>🔗</span>
                        <span style={{ fontWeight: 700, fontSize: 'var(--font-size-sm)', color: uploadMode === 'url' ? 'var(--color-blue)' : 'var(--color-ink)' }}>
                            Import from URL
                        </span>
                        <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                            Paste a direct image link and import a copy to ASATECHUB
                        </span>
                    </button>
                </div>

                {/* Upload / Import Active Zone */}
                {!isMaxReached ? (
                    uploadMode === 'device' ? (
                        <div
                            onDragOver={(e) => e.preventDefault()}
                            onDrop={(e) => {
                                e.preventDefault();
                                handleFiles(e.dataTransfer.files);
                            }}
                            style={{
                                border: '2px dashed var(--color-border)',
                                borderRadius: 'var(--radius-md)',
                                padding: 'var(--space-6)',
                                textAlign: 'center',
                                backgroundColor: 'var(--color-surface-alt)',
                                marginBottom: 'var(--space-5)',
                                cursor: uploading ? 'wait' : 'pointer',
                            }}
                            onClick={() => fileInputRef.current?.click()}
                        >
                            <input
                                ref={fileInputRef}
                                type="file"
                                multiple
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                style={{ display: 'none' }}
                                onChange={(e) => handleFiles(e.target.files)}
                                disabled={uploading}
                            />
                            <div style={{ fontSize: '32px', marginBottom: 'var(--space-2)' }}>📷</div>
                            <p style={{ fontWeight: 600, color: 'var(--color-ink)', marginBottom: '4px' }}>
                                {uploading ? 'Uploading photographs...' : 'Click or drag photos here to upload'}
                            </p>
                            <p style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                                Supported: JPG, PNG, WebP • Max 5MB per file • Up to {8 - photos.length} more photo(s)
                            </p>
                        </div>
                    ) : (
                        <form
                            onSubmit={handleImportFromUrl}
                            style={{
                                border: '1px solid var(--color-border)',
                                borderRadius: 'var(--radius-md)',
                                padding: 'var(--space-5)',
                                backgroundColor: 'var(--color-surface-alt)',
                                marginBottom: 'var(--space-5)',
                            }}
                        >
                            <label
                                htmlFor="image_url_input"
                                style={{
                                    display: 'block',
                                    fontSize: 'var(--font-size-sm)',
                                    fontWeight: 600,
                                    color: 'var(--color-ink)',
                                    marginBottom: 'var(--space-2)',
                                }}
                            >
                                Image URL
                            </label>
                            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 'var(--space-2)', alignItems: 'center' }}>
                                <div style={{ position: 'relative', flex: '1 1 280px' }}>
                                    <span
                                        style={{
                                            position: 'absolute',
                                            left: '12px',
                                            top: '50%',
                                            transform: 'translateY(-50%)',
                                            color: 'var(--color-muted)',
                                            fontSize: '14px',
                                        }}
                                    >
                                        🔗
                                    </span>
                                    <input
                                        id="image_url_input"
                                        type="url"
                                        value={imageUrl}
                                        onChange={(e) => setImageUrl(e.target.value)}
                                        placeholder="https://example.com/images/laptop.webp"
                                        disabled={importingUrl || isMaxReached}
                                        style={{
                                            width: '100%',
                                            padding: 'var(--space-2) var(--space-3) var(--space-2) 36px',
                                            borderRadius: 'var(--radius-sm)',
                                            border: '1px solid var(--color-border)',
                                            fontSize: 'var(--font-size-sm)',
                                            minHeight: 'var(--touch-target-min)',
                                            boxSizing: 'border-box',
                                        }}
                                    />
                                </div>
                                <button
                                    type="submit"
                                    disabled={importingUrl || isMaxReached || !imageUrl.trim()}
                                    style={{
                                        padding: 'var(--space-2) var(--space-5)',
                                        borderRadius: 'var(--radius-sm)',
                                        border: 'none',
                                        backgroundColor: 'var(--color-blue)',
                                        color: '#FFFFFF',
                                        fontWeight: 700,
                                        fontSize: 'var(--font-size-sm)',
                                        cursor: importingUrl || isMaxReached || !imageUrl.trim() ? 'not-allowed' : 'pointer',
                                        minHeight: 'var(--touch-target-min)',
                                        display: 'flex',
                                        alignItems: 'center',
                                        gap: 'var(--space-2)',
                                    }}
                                >
                                    {importingUrl ? 'Importing Image...' : '⬇ Import Image'}
                                </button>
                            </div>

                            {/* Copyright & Licensing Notice */}
                            <div
                                style={{
                                    marginTop: 'var(--space-3)',
                                    padding: 'var(--space-2) var(--space-3)',
                                    borderRadius: 'var(--radius-sm)',
                                    backgroundColor: '#EFF6FF',
                                    border: '1px solid #BFDBFE',
                                    color: '#1E40AF',
                                    fontSize: 'var(--font-size-xs)',
                                    display: 'flex',
                                    alignItems: 'center',
                                    gap: 'var(--space-2)',
                                }}
                            >
                                <span>ℹ️</span>
                                <span>
                                    <strong>Copyright & Permission:</strong> Only import images you own, are licensed to reproduce, or have explicit authorization to use. Public availability on the web does not confer reproduction rights.
                                </span>
                            </div>
                        </form>
                    )
                ) : (
                    <div
                        style={{
                            padding: 'var(--space-4)',
                            borderRadius: 'var(--radius-sm)',
                            backgroundColor: '#FEF3C7',
                            border: '1px solid #FDE68A',
                            color: '#92400E',
                            fontSize: 'var(--font-size-sm)',
                            marginBottom: 'var(--space-5)',
                            display: 'flex',
                            alignItems: 'center',
                            gap: 'var(--space-2)',
                        }}
                    >
                        <span>⚠️</span>
                        <span>
                            <strong>Photo Limit Reached:</strong> This product already has the maximum of 8 photographs allowed by DEC-P2-10. To add a new photo, remove an existing one first.
                        </span>
                    </div>
                )}

                {/* URL Success Notification */}
                {urlSuccess && (
                    <div
                        style={{
                            padding: 'var(--space-3) var(--space-4)',
                            borderRadius: 'var(--radius-sm)',
                            backgroundColor: '#DCFCE7',
                            border: '1px solid #86EFAC',
                            color: '#15803D',
                            fontSize: 'var(--font-size-sm)',
                            marginBottom: 'var(--space-4)',
                            fontWeight: 600,
                        }}
                    >
                        ✓ {urlSuccess}
                    </div>
                )}

                {/* Error Banner */}
                {(uploadError || urlError || errors.images || errors['images.0'] || errors.url) && (
                    <div
                        style={{
                            padding: 'var(--space-3) var(--space-4)',
                            borderRadius: 'var(--radius-sm)',
                            backgroundColor: '#FEE2E2',
                            border: '1px solid #FCA5A5',
                            color: 'var(--color-danger)',
                            fontSize: 'var(--font-size-sm)',
                            marginBottom: 'var(--space-4)',
                        }}
                    >
                        {uploadError || urlError || errors.images || errors['images.0'] || errors.url}
                    </div>
                )}

                {/* Gallery List */}
                {photos.length === 0 ? (
                    <div
                        style={{
                            textAlign: 'center',
                            padding: 'var(--space-6)',
                            border: '1px solid var(--color-border)',
                            borderRadius: 'var(--radius-sm)',
                            color: 'var(--color-muted)',
                            fontSize: 'var(--font-size-sm)',
                        }}
                    >
                        No photographs uploaded yet. Upload at least 1 photograph to satisfy the storefront publication checklist.
                    </div>
                ) : (
                    <div
                        style={{
                            display: 'grid',
                            gridTemplateColumns: 'repeat(auto-fill, minmax(260px, 1fr))',
                            gap: 'var(--space-4)',
                        }}
                    >
                        {photos.map((photo, index) => (
                            <div
                                key={photo.id}
                                style={{
                                    border: photo.is_primary ? '2px solid var(--color-blue)' : '1px solid var(--color-border)',
                                    borderRadius: 'var(--radius-sm)',
                                    backgroundColor: 'var(--color-surface)',
                                    overflow: 'hidden',
                                    display: 'flex',
                                    flexDirection: 'column',
                                    position: 'relative',
                                }}
                            >
                                {/* Thumbnail Container */}
                                <div
                                    style={{
                                        position: 'relative',
                                        width: '100%',
                                        height: '180px',
                                        backgroundColor: '#0F172A',
                                        display: 'flex',
                                        alignItems: 'center',
                                        justifyContent: 'center',
                                        overflow: 'hidden',
                                    }}
                                >
                                    <img
                                        src={photo.url}
                                        alt={photo.alt_text || 'Product photograph'}
                                        style={{
                                            maxWidth: '100%',
                                            maxHeight: '100%',
                                            objectFit: 'contain',
                                        }}
                                    />
                                    {photo.is_primary && (
                                        <span
                                            style={{
                                                position: 'absolute',
                                                top: '8px',
                                                left: '8px',
                                                backgroundColor: 'var(--color-blue)',
                                                color: '#FFFFFF',
                                                fontSize: '11px',
                                                fontWeight: 700,
                                                padding: '3px 8px',
                                                borderRadius: 'var(--radius-sm)',
                                                boxShadow: '0 2px 4px rgba(0,0,0,0.3)',
                                            }}
                                        >
                                            ★ Primary Photo
                                        </span>
                                    )}
                                    <span
                                        style={{
                                            position: 'absolute',
                                            top: '8px',
                                            right: '8px',
                                            backgroundColor: 'rgba(0,0,0,0.65)',
                                            color: '#FFFFFF',
                                            fontSize: '11px',
                                            fontWeight: 600,
                                            padding: '2px 6px',
                                            borderRadius: 'var(--radius-sm)',
                                        }}
                                    >
                                        #{photo.display_order}
                                    </span>
                                </div>

                                {/* Controls & Alt Text */}
                                <div style={{ padding: 'var(--space-3)', display: 'flex', flexDirection: 'column', gap: 'var(--space-2)', flex: 1 }}>
                                    {/* Origin Source Attribution (Staff Only) */}
                                    <div
                                        style={{
                                            padding: '6px 8px',
                                            borderRadius: 'var(--radius-sm)',
                                            backgroundColor: photo.source === 'url' ? '#EFF6FF' : 'var(--color-surface-alt)',
                                            border: '1px solid ' + (photo.source === 'url' ? '#BFDBFE' : 'var(--color-border)'),
                                            fontSize: '11px',
                                            display: 'flex',
                                            flexDirection: 'column',
                                            gap: '3px',
                                        }}
                                    >
                                        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: '4px', flexWrap: 'wrap' }}>
                                            <span style={{ fontWeight: 700, color: photo.source === 'url' ? '#1E40AF' : photo.source === 'device' ? 'var(--color-ink)' : 'var(--color-muted)' }}>
                                                {photo.source === 'url' ? '🔗 Imported from URL' : photo.source === 'device' ? '💻 Uploaded from Device' : '📁 Source Unknown'}
                                            </span>
                                            {photo.source === 'url' && photo.source_url && (
                                                <a
                                                    href={photo.source_url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    title={photo.source_url}
                                                    style={{
                                                        color: 'var(--color-blue)',
                                                        fontWeight: 600,
                                                        textDecoration: 'none',
                                                        display: 'inline-flex',
                                                        alignItems: 'center',
                                                        gap: '2px',
                                                        fontSize: '11px',
                                                    }}
                                                >
                                                    ↗ Open Original Image
                                                </a>
                                            )}
                                        </div>
                                        {photo.source === 'url' && photo.source_url && (
                                            <span
                                                title={photo.source_url}
                                                style={{
                                                    color: 'var(--color-muted)',
                                                    fontSize: '10px',
                                                    whiteSpace: 'nowrap',
                                                    overflow: 'hidden',
                                                    textOverflow: 'ellipsis',
                                                    display: 'block',
                                                }}
                                            >
                                                {photo.source_url}
                                            </span>
                                        )}
                                    </div>

                                    {/* Primary and Move Controls */}
                                    <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 'var(--space-1)' }}>
                                        {!photo.is_primary ? (
                                            <button
                                                type="button"
                                                onClick={() => handleSetPrimary(photo.id)}
                                                style={{
                                                    fontSize: '11px',
                                                    padding: '3px 8px',
                                                    borderRadius: 'var(--radius-sm)',
                                                    border: '1px solid var(--color-border)',
                                                    background: 'var(--color-surface)',
                                                    color: 'var(--color-ink)',
                                                    cursor: 'pointer',
                                                }}
                                            >
                                                Set as Primary
                                            </button>
                                        ) : (
                                            <span style={{ fontSize: '11px', color: '#15803D', fontWeight: 600 }}>
                                                ✓ Primary Storefront Photo
                                            </span>
                                        )}

                                        <div style={{ display: 'flex', gap: '4px' }}>
                                            <button
                                                type="button"
                                                onClick={() => handleMove(index, 'left')}
                                                disabled={index === 0}
                                                title="Move photograph earlier in sequence"
                                                style={{
                                                    padding: '3px 8px',
                                                    borderRadius: 'var(--radius-sm)',
                                                    border: '1px solid var(--color-border)',
                                                    background: index === 0 ? 'var(--color-surface-alt)' : 'var(--color-surface)',
                                                    color: index === 0 ? 'var(--color-muted)' : 'var(--color-ink)',
                                                    cursor: index === 0 ? 'default' : 'pointer',
                                                    fontSize: '12px',
                                                }}
                                            >
                                                ←
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => handleMove(index, 'right')}
                                                disabled={index === photos.length - 1}
                                                title="Move photograph later in sequence"
                                                style={{
                                                    padding: '3px 8px',
                                                    borderRadius: 'var(--radius-sm)',
                                                    border: '1px solid var(--color-border)',
                                                    background: index === photos.length - 1 ? 'var(--color-surface-alt)' : 'var(--color-surface)',
                                                    color: index === photos.length - 1 ? 'var(--color-muted)' : 'var(--color-ink)',
                                                    cursor: index === photos.length - 1 ? 'default' : 'pointer',
                                                    fontSize: '12px',
                                                }}
                                            >
                                                →
                                            </button>
                                        </div>
                                    </div>

                                    {/* Alt Text Input */}
                                    <div>
                                        <label
                                            htmlFor={`alt_${photo.id}`}
                                            style={{
                                                display: 'block',
                                                fontSize: '11px',
                                                fontWeight: 600,
                                                color: 'var(--color-ink)',
                                                marginBottom: '2px',
                                            }}
                                        >
                                            Alt Text (Required for publication)
                                        </label>
                                        <div style={{ display: 'flex', gap: '4px' }}>
                                            <input
                                                id={`alt_${photo.id}`}
                                                type="text"
                                                value={localAltTexts[photo.id] ?? ''}
                                                onChange={(e) =>
                                                    setLocalAltTexts((prev) => ({
                                                        ...prev,
                                                        [photo.id]: e.target.value,
                                                    }))
                                                }
                                                placeholder="e.g. Front view of laptop with display open"
                                                style={{
                                                    flex: 1,
                                                    fontSize: '11px',
                                                    padding: '4px 6px',
                                                    borderRadius: 'var(--radius-sm)',
                                                    border: !photo.alt_text ? '1px solid #F59E0B' : '1px solid var(--color-border)',
                                                }}
                                            />
                                            <button
                                                type="button"
                                                onClick={() => handleSaveAltText(photo.id)}
                                                disabled={savingAltId === photo.id}
                                                style={{
                                                    padding: '4px 8px',
                                                    fontSize: '11px',
                                                    borderRadius: 'var(--radius-sm)',
                                                    border: '1px solid var(--color-blue)',
                                                    backgroundColor: 'var(--color-blue)',
                                                    color: '#FFFFFF',
                                                    cursor: 'pointer',
                                                }}
                                            >
                                                {savingAltId === photo.id ? '...' : 'Save'}
                                            </button>
                                        </div>
                                        {!photo.alt_text && (
                                            <span style={{ fontSize: '10px', color: '#B45309', display: 'block', marginTop: '2px' }}>
                                                ⚠️ Missing alt text blocks publication
                                            </span>
                                        )}
                                    </div>

                                    {/* Delete Button */}
                                    <div style={{ marginTop: 'auto', paddingTop: 'var(--space-2)' }}>
                                        <button
                                            type="button"
                                            onClick={() => handleDelete(photo.id)}
                                            disabled={deletingId === photo.id}
                                            style={{
                                                width: '100%',
                                                padding: '4px',
                                                fontSize: '11px',
                                                borderRadius: 'var(--radius-sm)',
                                                border: '1px solid #FCA5A5',
                                                backgroundColor: '#FEF2F2',
                                                color: 'var(--color-danger)',
                                                cursor: 'pointer',
                                            }}
                                        >
                                            {deletingId === photo.id ? 'Deleting...' : 'Delete Photograph'}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
