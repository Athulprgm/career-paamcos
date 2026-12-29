@extends('superadmin.layouts.app')

@section('page-title', 'Mobile App & APK Release')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Mobile App &amp; APK Release</h1>
        <div class="page-breadcrumb">System / Official Download Page, Latest APK &amp; Google Play Status</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ $release['download_page_url'] }}" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-box-arrow-up-right me-1"></i> Official Download Page
        </a>
        <a href="{{ $release['google_play_route_url'] }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-google-play me-1"></i> Test Google Play Flow
        </a>
    </div>
</div>

<!-- Status KPI Summary -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body py-3">
                <div class="text-muted small">Latest APK</div>
                <div class="fw-bold fs-5 mt-1">
                    @if($release['has_apk'])
                        <span class="text-success">v{{ $release['apk_version'] ?? 'Latest' }}</span>
                    @else
                        <span class="text-secondary">Not Uploaded</span>
                    @endif
                </div>
                <div class="text-muted mt-1" style="font-size: 0.74rem;">
                    @if($release['has_apk'])
                        {{ $release['apk_formatted_size'] ?? 'Ready for download' }}
                        @if($release['apk_build_number'])
                            &bull; Build {{ $release['apk_build_number'] }}
                        @endif
                    @else
                        Upload an .apk file below
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body py-3">
                <div class="text-muted small">Google Play Status</div>
                <div class="fw-bold fs-6 mt-1">
                    @if($release['is_play_store_live'])
                        <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Published (Live)</span>
                    @else
                        <span class="badge bg-warning text-dark"><i class="bi bi-clock-history me-1"></i>Unpublished (Coming Soon)</span>
                    @endif
                </div>
                <div class="text-muted mt-1" style="font-size: 0.74rem;">
                    {{ $release['is_play_store_live'] ? 'Redirects straight to Play Store' : 'Shows Coming Soon + APK download' }}
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body py-3">
                <div class="text-muted small">Min. Android</div>
                <div class="fw-bold fs-5 mt-1 text-dark">Android {{ $release['min_android_version'] }}+</div>
                <div class="text-muted mt-1" style="font-size: 0.74rem;">Displayed on download page</div>
            </div>
        </div>
    </div>

    <div class="col-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body py-3">
                <div class="text-muted small">Last APK Update</div>
                <div class="fw-bold fs-6 mt-1 text-dark">
                    {{ $release['apk_updated_at'] ? $release['apk_updated_at']->format('d M Y, h:i A') : '—' }}
                </div>
                <div class="text-muted mt-1" style="font-size: 0.74rem;">
                    {{ $release['apk_file_name'] ?? 'No active file' }}
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Left Column: APK Upload & Google Play Settings -->
    <div class="col-12 col-lg-8 d-flex flex-column gap-4">

        <!-- Upload Latest APK -->
        <div class="card">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h6 class="card-title mb-0 fw-bold"><i class="bi bi-android2 text-success me-1"></i> Upload Latest Android APK</h6>
                    <div class="text-muted small">Stored securely outside public webroot and served via verified download route.</div>
                </div>
                @if($release['has_apk'])
                    <a href="{{ $release['apk_download_url'] }}" class="btn btn-sm btn-outline-success">
                        <i class="bi bi-download me-1"></i> Download Current
                    </a>
                @endif
            </div>
            <div class="card-body">
                <form id="apkChunkUploadForm"
                      action="{{ route('superadmin.app-release.upload-apk') }}"
                      method="POST"
                      data-no-loading
                      novalidate
                      data-init-url="{{ route('superadmin.app-release.chunks.init') }}"
                      data-upload-url="{{ route('superadmin.app-release.chunks.upload') }}"
                      data-complete-url="{{ route('superadmin.app-release.chunks.complete') }}"
                      data-cancel-url-template="{{ route('superadmin.app-release.chunks.cancel', ['uploadId' => '__UPLOAD_ID__']) }}"
                      data-chunk-size="{{ $chunkSizeBytes }}"
                      data-chunk-size-kb="{{ $chunkSizeKb }}"
                      data-max-size="{{ $maxApkSizeBytes }}"
                      data-max-size-mb="{{ $maxApkSizeMb }}">
                    @csrf

                    <div id="apkUploadAlert" class="alert d-none small mb-3" role="alert"></div>

                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label for="apk_version" class="form-label fw-semibold small">Version <span class="text-danger">*</span></label>
                            <input type="text"
                                   class="form-control @error('apk_version') is-invalid @enderror"
                                   id="apk_version"
                                   name="apk_version"
                                   value="{{ old('apk_version', $release['apk_version'] ?? '') }}"
                                   placeholder="e.g. 1.0.0"
                                   maxlength="40"
                                   required>
                            @error('apk_version')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="apk_build_number" class="form-label fw-semibold small">Build Number</label>
                            <input type="text"
                                   class="form-control @error('apk_build_number') is-invalid @enderror"
                                   id="apk_build_number"
                                   name="apk_build_number"
                                   value="{{ old('apk_build_number', $release['apk_build_number'] ?? '') }}"
                                   placeholder="e.g. 10"
                                   maxlength="30">
                            @error('apk_build_number')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="min_android_version_apk" class="form-label fw-semibold small">Min Android Version</label>
                            <input type="text"
                                   class="form-control @error('min_android_version') is-invalid @enderror"
                                   id="min_android_version_apk"
                                   name="min_android_version"
                                   value="{{ old('min_android_version', $release['min_android_version']) }}"
                                   placeholder="e.g. 8.0"
                                   maxlength="20">
                            @error('min_android_version')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label for="apk_file" class="form-label fw-semibold small">APK File (.apk) <span class="text-danger">*</span></label>
                            <input type="file"
                                   class="form-control @error('apk_file') is-invalid @enderror"
                                   id="apk_file"
                                   accept=".apk,application/vnd.android.package-archive"
                                   required>
                            <div class="form-text">
                                Uploads up to <strong>{{ $maxApkSizeMb }} MB</strong> in <strong>{{ $chunkSizeKb }} KB chunks</strong> (avoids Nginx 413 limits) and validates ZIP/AndroidManifest.xml structure.
                                <span class="text-muted">PHP limits: <code>upload_max_filesize={{ $phpUploadMax }}</code>, <code>post_max_size={{ $phpPostMax }}</code>.</span>
                            </div>
                            <div id="apkFileSelectionInfo" class="small text-muted mt-1 d-none"></div>
                            @error('apk_file')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label for="apk_release_notes" class="form-label fw-semibold small">Release Notes (What&rsquo;s New)</label>
                            <textarea class="form-control @error('apk_release_notes') is-invalid @enderror"
                                      id="apk_release_notes"
                                      name="apk_release_notes"
                                      rows="3"
                                      maxlength="1500"
                                      placeholder="Short summary of fixes or new features shown on the Official Download Page.">{{ old('apk_release_notes', $release['apk_release_notes'] ?? '') }}</textarea>
                            @error('apk_release_notes')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <!-- Chunked Upload Real-Time Progress Panel -->
                    <div id="apkUploadProgressPanel" class="mt-3 p-3 rounded border bg-light d-none" aria-live="polite">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                            <span id="apkUploadStatusText" class="small fw-semibold text-dark">Preparing upload...</span>
                            <span id="apkUploadPercentBadge" class="badge bg-success font-monospace">0%</span>
                        </div>
                        <div class="progress" style="height: 10px;">
                            <div id="apkUploadProgressBar"
                                 class="progress-bar progress-bar-striped progress-bar-animated bg-success"
                                 role="progressbar"
                                 style="width: 0%;"
                                 aria-valuenow="0"
                                 aria-valuemin="0"
                                 aria-valuemax="100"></div>
                        </div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2 small text-muted">
                            <span id="apkUploadDetailsText">0 B / 0 B</span>
                            <span id="apkUploadMetaText">Chunk 0 of 0</span>
                        </div>
                    </div>

                    <div class="mt-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <button type="submit" id="apkUploadSubmitBtn" class="btn btn-success btn-sm px-3">
                                <i class="bi bi-cloud-arrow-up me-1"></i> Upload &amp; Publish Latest APK
                            </button>
                            <button type="button" id="apkUploadCancelBtn" class="btn btn-outline-danger btn-sm d-none">
                                <i class="bi bi-x-circle me-1"></i> Cancel Upload
                            </button>
                        </div>

                        @if($release['has_apk'])
                            <span class="text-muted small font-monospace text-truncate" style="max-width: 340px;" title="{{ $release['apk_sha256'] }}">
                                SHA-256: {{ \Illuminate\Support\Str::limit($release['apk_sha256'] ?? '', 22) }}
                            </span>
                        @endif
                    </div>
                </form>

                @if($release['has_apk'])
                    <hr class="my-4">
                    <form action="{{ route('superadmin.app-release.apk.destroy') }}" method="POST"
                          data-confirm="Remove the currently published APK? Agents will not be able to download it until a new APK is uploaded."
                          data-confirm-title="Remove APK Release"
                          data-confirm-type="danger"
                          data-confirm-btn="Remove APK">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm">
                            <i class="bi bi-trash3 me-1"></i> Remove Current APK
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <!-- Google Play Publication Status -->
        <div class="card">
            <div class="card-header bg-white py-3">
                <h6 class="card-title mb-0 fw-bold"><i class="bi bi-google-play text-primary me-1"></i> Google Play Store Routing</h6>
                <div class="text-muted small">Controls whether the Google Play button redirects to the Play Store or shows the Coming Soon page with APK fallback.</div>
            </div>
            <div class="card-body">
                <form action="{{ route('superadmin.app-release.settings.update') }}" method="POST">
                    @csrf
                    @method('PUT')

                    <div class="form-check form-switch mb-3 p-3 rounded border bg-light d-flex align-items-start gap-3">
                        <input class="form-check-input mt-1 ms-0 flex-shrink-0"
                               type="checkbox"
                               role="switch"
                               id="play_store_published"
                               name="play_store_published"
                               value="1"
                               {{ old('play_store_published', $release['play_store_published']) ? 'checked' : '' }}>
                        <label class="form-check-label" for="play_store_published">
                            <span class="fw-semibold d-block">Published on Google Play Store</span>
                            <span class="text-muted small">
                                When <strong>off (Unpublished)</strong>, clicking Google Play opens our <em>Coming Soon</em> page with a direct <strong>Download APK</strong> button.
                                When <strong>on (Published)</strong>, clicking Google Play redirects straight to the Play Store URL below.
                            </span>
                        </label>
                    </div>

                    <div class="row g-3">
                        <div class="col-12 col-md-8">
                            <label for="play_store_url" class="form-label fw-semibold small">Google Play Store URL (HTTPS)</label>
                            <input type="url"
                                   class="form-control @error('play_store_url') is-invalid @enderror"
                                   id="play_store_url"
                                   name="play_store_url"
                                   value="{{ old('play_store_url', $release['play_store_url'] ?? '') }}"
                                   placeholder="https://play.google.com/store/apps/details?id=in.paamcos.agent">
                            <div class="form-text">Required when Published is enabled. Must start with <code>https://play.google.com/</code>.</div>
                            @error('play_store_url')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="min_android_version_settings" class="form-label fw-semibold small">Min Android Version</label>
                            <input type="text"
                                   class="form-control @error('min_android_version') is-invalid @enderror"
                                   id="min_android_version_settings"
                                   name="min_android_version"
                                   value="{{ old('min_android_version', $release['min_android_version']) }}"
                                   placeholder="8.0">
                            @error('min_android_version')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="mt-4">
                        <button type="submit" class="btn btn-dark btn-sm px-3">
                            <i class="bi bi-check2-circle me-1"></i> Save Google Play Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Column: Official QR Code & Distribution Flow -->
    <div class="col-12 col-lg-4 d-flex flex-column gap-4">

        <!-- Official QR Code Card -->
        <div class="card">
            <div class="card-header bg-white py-3">
                <h6 class="card-title mb-0 fw-bold"><i class="bi bi-qr-code me-1"></i> Official Download QR Code</h6>
                <div class="text-muted small">Share on posters, ID cards, or branch desks.</div>
            </div>
            <div class="card-body text-center">
                <div class="d-inline-block p-2 bg-white rounded border shadow-sm mb-3">
                    <img src="{{ $qrDataUri }}" alt="QR Code for Official Download Page" style="width: 210px; height: 210px; display: block;">
                </div>

                <div class="input-group input-group-sm mb-3">
                    <input type="text" class="form-control font-monospace" id="officialDownloadUrlInput" value="{{ $release['download_page_url'] }}" readonly>
                    <button type="button" class="btn btn-outline-secondary" id="copyDownloadUrlBtn">
                        <i class="bi bi-clipboard me-1"></i> Copy
                    </button>
                </div>

                <div class="d-grid gap-2">
                    <a href="{{ route('app.download.qr', ['size' => 512, 'download' => 1]) }}" class="btn btn-outline-dark btn-sm">
                        <i class="bi bi-download me-1"></i> Download QR Code (SVG)
                    </a>
                    <a href="{{ $release['download_page_url'] }}" target="_blank" rel="noopener" class="btn btn-light border btn-sm">
                        <i class="bi bi-eye me-1"></i> Preview Download Page
                    </a>
                </div>
            </div>
        </div>

        <!-- Distribution Flow Reference -->
        <div class="card">
            <div class="card-header bg-white py-3">
                <h6 class="card-title mb-0 fw-bold"><i class="bi bi-diagram-3 me-1"></i> Active Distribution Flow</h6>
            </div>
            <div class="card-body small text-muted">
                <ul class="list-unstyled mb-0 d-flex flex-column gap-2">
                    <li><strong class="text-dark">1. Entry Points:</strong> Agent Emails, Web Portal &amp; QR Code all open the Official Download Page.</li>
                    <li><strong class="text-dark">2. Download APK:</strong> Streams the latest uploaded APK ({{ $release['has_apk'] ? 'v' . ($release['apk_version'] ?? 'Latest') : 'pending upload' }}).</li>
                    <li>
                        <strong class="text-dark">3. Google Play:</strong>
                        @if($release['is_play_store_live'])
                            <span class="text-success fw-semibold">Published</span> &rarr; redirects to Play Store.
                        @else
                            <span class="text-warning-emphasis fw-semibold">Unpublished</span> &rarr; Coming Soon &rarr; Download APK.
                        @endif
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const copyBtn = document.getElementById('copyDownloadUrlBtn');
        const urlInput = document.getElementById('officialDownloadUrlInput');
        if (copyBtn && urlInput) {
            copyBtn.addEventListener('click', function () {
                const value = urlInput.value;
                if (navigator.clipboard && value) {
                    navigator.clipboard.writeText(value).then(function () {
                        const original = copyBtn.innerHTML;
                        copyBtn.innerHTML = '<i class="bi bi-check2 me-1"></i> Copied';
                        setTimeout(function () {
                            copyBtn.innerHTML = original;
                        }, 1800);
                    });
                } else {
                    urlInput.select();
                    document.execCommand('copy');
                }
            });
        }

        const form = document.getElementById('apkChunkUploadForm');
        if (!form) {
            return;
        }

        const initUrl = form.dataset.initUrl;
        const uploadUrl = form.dataset.uploadUrl;
        const completeUrl = form.dataset.completeUrl;
        const cancelUrlTemplate = form.dataset.cancelUrlTemplate;
        const chunkSize = parseInt(form.dataset.chunkSize || '524288', 10);
        const maxApkSize = parseInt(form.dataset.maxSize || '268435456', 10);
        const maxApkSizeMb = parseInt(form.dataset.maxSizeMb || '256', 10);
        const maxChunkRetries = 3;
        const retryBaseDelayMs = 1000;
        const versionRegex = /^v?\d+(\.\d+){0,3}([+-][A-Za-z0-9.-]+)?$/;

        const fileInput = document.getElementById('apk_file');
        const versionInput = document.getElementById('apk_version');
        const buildInput = document.getElementById('apk_build_number');
        const minAndroidInput = document.getElementById('min_android_version_apk');
        const releaseNotesInput = document.getElementById('apk_release_notes');
        const fileSelectionInfo = document.getElementById('apkFileSelectionInfo');
        const alertBox = document.getElementById('apkUploadAlert');
        const progressPanel = document.getElementById('apkUploadProgressPanel');
        const progressBar = document.getElementById('apkUploadProgressBar');
        const percentBadge = document.getElementById('apkUploadPercentBadge');
        const statusText = document.getElementById('apkUploadStatusText');
        const detailsText = document.getElementById('apkUploadDetailsText');
        const metaText = document.getElementById('apkUploadMetaText');
        const submitBtn = document.getElementById('apkUploadSubmitBtn');
        const cancelBtn = document.getElementById('apkUploadCancelBtn');

        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        const csrfInput = form.querySelector('input[name="_token"]');

        let isUploading = false;
        let isCancelled = false;
        let activeUploadId = null;
        let activeXhr = null;

        function getCsrfToken() {
            return (csrfMeta && csrfMeta.getAttribute('content')) || (csrfInput ? csrfInput.value : '');
        }

        function formatBytes(bytes) {
            if (!bytes || bytes <= 0) {
                return '0 B';
            }
            if (bytes < 1024) {
                return bytes + ' B';
            }
            const units = ['KB', 'MB', 'GB'];
            let size = bytes / 1024;
            let unitIndex = 0;
            while (size >= 1024 && unitIndex < units.length - 1) {
                size /= 1024;
                unitIndex++;
            }
            return (size >= 10 ? size.toFixed(1) : size.toFixed(2)) + ' ' + units[unitIndex];
        }

        function showAlert(message, type) {
            alertBox.className = 'alert alert-' + type + ' small mb-3';
            alertBox.textContent = message;
        }

        function clearAlert() {
            alertBox.className = 'alert d-none small mb-3';
            alertBox.textContent = '';
        }

        function setProgress(percent, status, details, meta, stateClass) {
            const clamped = Math.max(0, Math.min(100, Math.round(percent)));
            progressPanel.classList.remove('d-none');
            progressBar.style.width = clamped + '%';
            progressBar.setAttribute('aria-valuenow', String(clamped));
            percentBadge.textContent = clamped + '%';
            statusText.textContent = status;
            if (details !== undefined) {
                detailsText.textContent = details;
            }
            if (meta !== undefined) {
                metaText.textContent = meta;
            }

            const barColor = stateClass || 'bg-success';
            progressBar.className = 'progress-bar ' + (clamped < 100 && barColor !== 'bg-danger' ? 'progress-bar-striped progress-bar-animated ' : '') + barColor;
            percentBadge.className = 'badge font-monospace ' + barColor;
        }

        function setControlsDisabled(disabled) {
            [fileInput, versionInput, buildInput, minAndroidInput, releaseNotesInput, submitBtn].forEach(function (el) {
                if (el) {
                    el.disabled = disabled;
                }
            });
            if (disabled) {
                cancelBtn.classList.remove('d-none');
            } else {
                cancelBtn.classList.add('d-none');
            }
        }

        function handleBeforeUnload(event) {
            if (!isUploading) {
                return;
            }
            event.preventDefault();
            event.returnValue = '';
        }

        function delay(ms) {
            return new Promise(function (resolve) {
                setTimeout(resolve, ms);
            });
        }

        async function sha256Hex(blob) {
            if (!window.crypto || !window.crypto.subtle || typeof blob.arrayBuffer !== 'function') {
                return null;
            }
            try {
                const buffer = await blob.arrayBuffer();
                const digest = await window.crypto.subtle.digest('SHA-256', buffer);
                const bytes = Array.from(new Uint8Array(digest));
                return bytes.map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
            } catch (e) {
                return null;
            }
        }

        function extractJsonError(status, responseText, fallback) {
            let parsed = null;
            try {
                parsed = responseText ? JSON.parse(responseText) : null;
            } catch (e) {
                parsed = null;
            }

            if (parsed && parsed.message) {
                return parsed.message;
            }

            if (status === 401 || status === 419) {
                return 'Your session has expired. Please refresh the page and sign in again.';
            }
            if (status === 403) {
                return 'You do not have permission to upload APK releases.';
            }
            if (status === 413) {
                return 'The server rejected a 512 KB upload chunk (HTTP 413). Please contact hosting support.';
            }

            return fallback || ('Request failed with HTTP ' + status + '.');
        }

        function isRetryableStatus(status) {
            return status === 0 || status === 408 || status === 429 || status === 500 || status === 502 || status === 503 || status === 504;
        }

        function isAuthRedirect(xhr) {
            if (!xhr.responseURL) {
                return false;
            }
            return xhr.responseURL.indexOf('/login') !== -1;
        }

        async function cancelServerSession(uploadId) {
            if (!uploadId) {
                return;
            }
            const url = cancelUrlTemplate.replace('__UPLOAD_ID__', encodeURIComponent(uploadId));
            try {
                await fetch(url, {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
            } catch (e) {
                // Best-effort cleanup; stale sessions are pruned automatically after 24 hours.
            }
        }

        function uploadChunkOnce(uploadId, chunkIndex, chunkBlob, chunkHash, onProgress) {
            return new Promise(function (resolve, reject) {
                const xhr = new XMLHttpRequest();
                activeXhr = xhr;

                const formData = new FormData();
                formData.append('_token', getCsrfToken());
                formData.append('upload_id', uploadId);
                formData.append('chunk_index', String(chunkIndex));
                formData.append('chunk', chunkBlob, 'chunk_' + chunkIndex + '.part');
                if (chunkHash) {
                    formData.append('chunk_sha256', chunkHash);
                }

                xhr.open('POST', uploadUrl, true);
                xhr.setRequestHeader('Accept', 'application/json');
                xhr.setRequestHeader('X-CSRF-TOKEN', getCsrfToken());
                xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                xhr.timeout = 60000;

                xhr.upload.onprogress = function (event) {
                    if (event.lengthComputable && typeof onProgress === 'function') {
                        onProgress(event.loaded);
                    }
                };

                xhr.onload = function () {
                    activeXhr = null;
                    if (isAuthRedirect(xhr)) {
                        const err = new Error('Your session has expired. Please refresh the page and sign in again.');
                        err.retryable = false;
                        reject(err);
                        return;
                    }

                    if (xhr.status >= 200 && xhr.status < 300) {
                        try {
                            resolve(JSON.parse(xhr.responseText || '{}'));
                        } catch (e) {
                            const err = new Error('Unexpected response received for chunk ' + (chunkIndex + 1) + '.');
                            err.retryable = true;
                            reject(err);
                        }
                        return;
                    }

                    const err = new Error(extractJsonError(
                        xhr.status,
                        xhr.responseText,
                        'Failed to upload chunk ' + (chunkIndex + 1) + '.'
                    ));
                    err.retryable = isRetryableStatus(xhr.status);
                    reject(err);
                };

                xhr.onerror = function () {
                    activeXhr = null;
                    const err = new Error('Network error while uploading chunk ' + (chunkIndex + 1) + '.');
                    err.retryable = true;
                    reject(err);
                };

                xhr.ontimeout = function () {
                    activeXhr = null;
                    const err = new Error('Timed out while uploading chunk ' + (chunkIndex + 1) + '.');
                    err.retryable = true;
                    reject(err);
                };

                xhr.onabort = function () {
                    activeXhr = null;
                    const err = new Error('Upload cancelled.');
                    err.aborted = true;
                    err.retryable = false;
                    reject(err);
                };

                xhr.send(formData);
            });
        }

        async function uploadChunkWithRetry(uploadId, chunkIndex, totalChunks, chunkBlob, completedBytes, totalSize, startTime) {
            const chunkHash = await sha256Hex(chunkBlob);
            let attempt = 0;

            while (true) {
                if (isCancelled) {
                    const abortErr = new Error('Upload cancelled.');
                    abortErr.aborted = true;
                    throw abortErr;
                }

                try {
                    return await uploadChunkOnce(uploadId, chunkIndex, chunkBlob, chunkHash, function (loadedInChunk) {
                        const currentBytes = Math.min(totalSize, completedBytes + loadedInChunk);
                        const pct = Math.min(99, (currentBytes / totalSize) * 100);
                        const elapsedSec = Math.max(0.1, (Date.now() - startTime) / 1000);
                        const speedText = formatBytes(Math.round(currentBytes / elapsedSec)) + '/s';
                        setProgress(
                            pct,
                            'Uploading APK in 512 KB chunks...',
                            formatBytes(currentBytes) + ' / ' + formatBytes(totalSize) + ' (' + speedText + ')',
                            'Chunk ' + (chunkIndex + 1) + ' of ' + totalChunks
                        );
                    });
                } catch (err) {
                    if (isCancelled || err.aborted) {
                        throw err;
                    }

                    if (!err.retryable || attempt >= maxChunkRetries) {
                        throw err;
                    }

                    attempt++;
                    const waitMs = retryBaseDelayMs * Math.pow(2, attempt - 1);
                    setProgress(
                        Math.min(99, (completedBytes / totalSize) * 100),
                        'Retrying chunk ' + (chunkIndex + 1) + ' of ' + totalChunks + ' (attempt ' + attempt + '/' + maxChunkRetries + ')...',
                        formatBytes(completedBytes) + ' / ' + formatBytes(totalSize),
                        'Waiting ' + (waitMs / 1000) + 's before retry',
                        'bg-warning'
                    );
                    await delay(waitMs);
                }
            }
        }

        function validateInputs() {
            const file = fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
            const version = (versionInput.value || '').trim();
            const buildNumber = (buildInput.value || '').trim();
            const minAndroid = (minAndroidInput.value || '').trim();
            const releaseNotes = releaseNotesInput.value || '';

            if (!version || !versionRegex.test(version) || version.length > 40) {
                return 'Enter a valid version number such as 1.0.0 or 1.2.3.';
            }
            if (buildNumber.length > 30) {
                return 'Build number must not exceed 30 characters.';
            }
            if (minAndroid.length > 20) {
                return 'Minimum Android version must not exceed 20 characters.';
            }
            if (releaseNotes.length > 1500) {
                return 'Release notes must not exceed 1500 characters.';
            }
            if (!file) {
                return 'Please choose an Android APK (.apk) file to upload.';
            }
            if (!file.name.toLowerCase().endsWith('.apk')) {
                return 'Only Android APK (.apk) files are accepted.';
            }
            if (file.size <= 0) {
                return 'The selected APK file is empty.';
            }
            if (file.size > maxApkSize) {
                return 'The APK file must not exceed ' + maxApkSizeMb + ' MB (selected file is ' + formatBytes(file.size) + ').';
            }

            return null;
        }

        fileInput.addEventListener('change', function () {
            clearAlert();
            const file = fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
            if (!file) {
                fileSelectionInfo.classList.add('d-none');
                fileSelectionInfo.textContent = '';
                return;
            }

            const totalChunks = Math.ceil(file.size / chunkSize);
            fileSelectionInfo.classList.remove('d-none');
            if (!file.name.toLowerCase().endsWith('.apk')) {
                fileSelectionInfo.className = 'small text-danger mt-1';
                fileSelectionInfo.textContent = 'Invalid file type. Only .apk files are allowed.';
            } else if (file.size > maxApkSize) {
                fileSelectionInfo.className = 'small text-danger mt-1';
                fileSelectionInfo.textContent = 'File is too large (' + formatBytes(file.size) + '). Maximum allowed size is ' + maxApkSizeMb + ' MB.';
            } else {
                fileSelectionInfo.className = 'small text-success mt-1';
                fileSelectionInfo.textContent = 'Selected: ' + file.name + ' (' + formatBytes(file.size) + ') — will upload in ' + totalChunks + ' chunk(s) of 512 KB.';
            }
        });

        cancelBtn.addEventListener('click', function () {
            if (!isUploading) {
                return;
            }
            isCancelled = true;
            if (activeXhr) {
                activeXhr.abort();
            }
        });

        form.addEventListener('submit', async function (event) {
            event.preventDefault();

            if (isUploading) {
                return;
            }

            clearAlert();
            const validationError = validateInputs();
            if (validationError) {
                showAlert(validationError, 'danger');
                return;
            }

            const file = fileInput.files[0];
            isUploading = true;
            isCancelled = false;
            activeUploadId = null;
            setControlsDisabled(true);
            window.addEventListener('beforeunload', handleBeforeUnload);

            const totalChunksExpected = Math.ceil(file.size / chunkSize);
            setProgress(
                0,
                'Initializing secure upload session...',
                '0 B / ' + formatBytes(file.size),
                totalChunksExpected + ' chunk(s) prepared'
            );

            try {
                const initResponse = await fetch(initUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        original_filename: file.name,
                        total_size: file.size,
                        apk_version: versionInput.value.trim(),
                        apk_build_number: buildInput.value.trim() || null,
                        min_android_version: minAndroidInput.value.trim() || null,
                        apk_release_notes: releaseNotesInput.value || null,
                    }),
                });

                if (initResponse.redirected && initResponse.url.indexOf('/login') !== -1) {
                    throw new Error('Your session has expired. Please refresh the page and sign in again.');
                }

                const initText = await initResponse.text();
                if (!initResponse.ok) {
                    throw new Error(extractJsonError(initResponse.status, initText, 'Unable to initialize APK upload.'));
                }

                const session = JSON.parse(initText);
                activeUploadId = session.upload_id;
                const serverChunkSize = parseInt(session.chunk_size || String(chunkSize), 10);
                const totalChunks = parseInt(session.total_chunks || String(totalChunksExpected), 10);
                const startTime = Date.now();
                let completedBytes = 0;

                for (let chunkIndex = 0; chunkIndex < totalChunks; chunkIndex++) {
                    if (isCancelled) {
                        const abortErr = new Error('Upload cancelled.');
                        abortErr.aborted = true;
                        throw abortErr;
                    }

                    const start = chunkIndex * serverChunkSize;
                    const end = Math.min(file.size, start + serverChunkSize);
                    const chunkBlob = file.slice(start, end);

                    await uploadChunkWithRetry(
                        activeUploadId,
                        chunkIndex,
                        totalChunks,
                        chunkBlob,
                        completedBytes,
                        file.size,
                        startTime
                    );

                    completedBytes += (end - start);
                    const pct = Math.min(99, (completedBytes / file.size) * 100);
                    const elapsedSec = Math.max(0.1, (Date.now() - startTime) / 1000);
                    const speedText = formatBytes(Math.round(completedBytes / elapsedSec)) + '/s';
                    setProgress(
                        pct,
                        'Uploading APK in 512 KB chunks...',
                        formatBytes(completedBytes) + ' / ' + formatBytes(file.size) + ' (' + speedText + ')',
                        'Chunk ' + (chunkIndex + 1) + ' of ' + totalChunks + ' uploaded'
                    );
                }

                setProgress(
                    99,
                    'Assembling chunks and verifying AndroidManifest.xml...',
                    formatBytes(file.size) + ' / ' + formatBytes(file.size),
                    'Finalizing release'
                );

                const completeResponse = await fetch(completeUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        upload_id: activeUploadId,
                    }),
                });

                if (completeResponse.redirected && completeResponse.url.indexOf('/login') !== -1) {
                    throw new Error('Your session has expired. Please refresh the page and sign in again.');
                }

                const completeText = await completeResponse.text();
                if (!completeResponse.ok) {
                    throw new Error(extractJsonError(completeResponse.status, completeText, 'Failed to assemble and publish APK.'));
                }

                const result = JSON.parse(completeText);
                activeUploadId = null;
                isUploading = false;
                window.removeEventListener('beforeunload', handleBeforeUnload);

                setProgress(
                    100,
                    'Upload complete! Publishing release...',
                    formatBytes(file.size) + ' / ' + formatBytes(file.size),
                    'Reloading page...',
                    'bg-success'
                );

                if (typeof window.showToast === 'function' && result.message) {
                    window.showToast(result.message, 'success');
                }

                setTimeout(function () {
                    window.location.href = result.redirect_url || window.location.href;
                }, 400);
            } catch (err) {
                const wasCancelled = isCancelled || (err && err.aborted);
                if (activeUploadId) {
                    await cancelServerSession(activeUploadId);
                    activeUploadId = null;
                }

                isUploading = false;
                activeXhr = null;
                window.removeEventListener('beforeunload', handleBeforeUnload);
                setControlsDisabled(false);

                if (wasCancelled) {
                    setProgress(0, 'Upload cancelled.', 'Temporary chunks were deleted. Previous APK remains live.', 'Cancelled', 'bg-secondary');
                    showAlert('Upload cancelled. Your previous APK release has been preserved.', 'warning');
                } else {
                    const message = (err && err.message) ? err.message : 'An error occurred while uploading the APK.';
                    setProgress(0, 'Upload failed.', 'Temporary chunks were cleaned up. Previous APK remains live.', 'Failed', 'bg-danger');
                    showAlert(message, 'danger');
                    if (typeof window.showToast === 'function') {
                        window.showToast(message, 'error');
                    }
                }
            }
        });
    });
</script>
@endpush
