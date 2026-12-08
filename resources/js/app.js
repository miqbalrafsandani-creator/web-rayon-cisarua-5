import {
    ArrowLeft,
    ArrowRight,
    Award,
    BookOpen,
    Briefcase,
    Calendar,
    CalendarCheck,
    CalendarDays,
    CalendarPlus,
    Building2,
    Check,
    ChevronDown,
    CircleAlert,
    ClipboardList,
    Clock,
    Download,
    Droplets,
    Eye,
    FileText,
    GraduationCap,
    History,
    Image as ImageIcon,
    Info,
    KeyRound,
    LayoutDashboard,
    LogOut,
    Mail,
    Map,
    MapPin,
    Megaphone,
    Paperclip,
    Pencil,
    Plus,
    Printer,
    Save,
    Search,
    ShieldCheck,
    Sparkles,
    Thermometer,
    Trash2,
    TriangleAlert,
    Upload,
    UserCheck,
    UserPlus,
    UserRound,
    UserX,
    Users,
    X,
    createIcons,
} from 'lucide';

const icons = {
    ArrowLeft,
    ArrowRight,
    Award,
    BookOpen,
    Briefcase,
    Calendar,
    CalendarCheck,
    CalendarDays,
    CalendarPlus,
    Building2,
    Check,
    ChevronDown,
    CircleAlert,
    ClipboardList,
    Clock,
    Download,
    Droplets,
    Eye,
    FileText,
    GraduationCap,
    History,
    ImageIcon,
    Info,
    KeyRound,
    LayoutDashboard,
    LogOut,
    Mail,
    Map,
    MapPin,
    Megaphone,
    Paperclip,
    Pencil,
    Plus,
    Printer,
    Save,
    Search,
    ShieldCheck,
    Sparkles,
    Thermometer,
    Trash2,
    TriangleAlert,
    Upload,
    UserCheck,
    UserPlus,
    UserRound,
    UserX,
    Users,
    X,
};

function renderIcons() {
    createIcons({
        icons,
        attrs: {
            'stroke-width': 1.75,
            'aria-hidden': 'true',
        },
    });
}

/**
 * Pilihan rombel pada form siswa mengikuti kelas dan jurusan terpilih.
 */
function initRombelBuilder() {
    const classSelect = document.getElementById('class_level');
    const majorSelect = document.getElementById('major');
    const rombelSelect = document.getElementById('rombel');

    if (!classSelect || !majorSelect || !rombelSelect) {
        return;
    }

    const rombelPerClass = parseInt(rombelSelect.dataset.rombelPerClass || '6', 10);

    function rebuild(reset) {
        const level = classSelect.value;
        const major = majorSelect.value;
        const previous = reset ? '' : rombelSelect.value;

        rombelSelect.innerHTML = '';

        if (!level || !major) {
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = 'Pilih kelas dan jurusan terlebih dahulu';
            rombelSelect.append(placeholder);
            rombelSelect.disabled = true;

            return;
        }

        const blank = document.createElement('option');
        blank.value = '';
        blank.textContent = 'Pilih rombel';
        rombelSelect.append(blank);

        for (let i = 1; i <= rombelPerClass; i++) {
            const value = `${major} ${level}-${i}`;
            const option = document.createElement('option');
            option.value = value;
            option.textContent = value;
            option.selected = value === previous;
            rombelSelect.append(option);
        }

        rombelSelect.disabled = false;
    }

    classSelect.addEventListener('change', () => rebuild(true));
    majorSelect.addEventListener('change', () => rebuild(true));

    rebuild(false);
}

/**
 * Pencarian siswa (autocomplete) pada halaman piket.
 */
function initStudentPicker(picker) {
    const searchInput = picker.querySelector('[data-student-search]');
    const hiddenInput = picker.querySelector('[data-student-id]');
    const results = picker.querySelector('[data-student-results]');
    const info = picker.querySelector('[data-student-info]');
    const endpoint = picker.dataset.endpoint;

    if (!searchInput || !hiddenInput || !results || !info || !endpoint) {
        return;
    }

    let timer = null;
    let controller = null;
    let activeIndex = -1;

    function hideResults() {
        results.classList.add('hidden');
        results.innerHTML = '';
        activeIndex = -1;
    }

    function showMessage(message) {
        results.innerHTML = '';
        const item = document.createElement('p');
        item.className = 'px-3.5 py-2.5 text-sm text-muted';
        item.textContent = message;
        results.append(item);
        results.classList.remove('hidden');
    }

    function selectStudent(student) {
        hiddenInput.value = student.id;
        searchInput.value = student.full_name;
        info.textContent = 'NIS ' + student.nis + ' • ' + student.class_level + ' ' + student.major + ' • ' + student.rombel;
        hideResults();
    }

    function render(students) {
        results.innerHTML = '';
        activeIndex = -1;

        if (!students.length) {
            showMessage('Siswa tidak ditemukan.');
            return;
        }

        students.forEach(function (student) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'block w-full px-3.5 py-2.5 text-left text-sm text-ink transition hover:bg-brand-50';

            const name = document.createElement('span');
            name.className = 'font-medium';
            name.textContent = student.full_name;

            const detail = document.createElement('span');
            detail.className = 'block text-xs text-muted';
            detail.textContent = 'NIS ' + student.nis + ' • ' + student.rombel;

            button.append(name, detail);
            button.addEventListener('click', function () {
                selectStudent(student);
            });

            results.append(button);
        });

        results.classList.remove('hidden');
    }

    function search() {
        const keyword = searchInput.value.trim();

        if (keyword.length < 2) {
            hideResults();
            return;
        }

        if (controller) {
            controller.abort();
        }

        controller = new AbortController();
        showMessage('Mencari siswa...');

        fetch(endpoint + '?q=' + encodeURIComponent(keyword), {
            headers: { 'Accept': 'application/json' },
            signal: controller.signal,
        })
            .then(function (response) {
                return response.json();
            })
            .then(render)
            .catch(function () {});
    }

    searchInput.addEventListener('input', function () {
        hiddenInput.value = '';
        info.textContent = '';
        clearTimeout(timer);
        timer = setTimeout(search, 250);
    });

    searchInput.addEventListener('keydown', function (event) {
        const items = Array.from(results.querySelectorAll('button'));

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            if (! items.length) {
                return;
            }

            event.preventDefault();
            activeIndex = event.key === 'ArrowDown'
                ? Math.min(activeIndex + 1, items.length - 1)
                : Math.max(activeIndex - 1, 0);
            items.forEach(function (item, itemIndex) {
                item.classList.toggle('bg-brand-50', itemIndex === activeIndex);
            });
        } else if (event.key === 'Enter' && activeIndex >= 0 && items[activeIndex]) {
            event.preventDefault();
            items[activeIndex].click();
        } else if (event.key === 'Escape') {
            hideResults();
        }
    });

    const form = picker.closest('form');

    if (form) {
        form.addEventListener('submit', function (event) {
            if (! hiddenInput.value && searchInput.value.trim() !== '') {
                event.preventDefault();
                alert('Pilih nama siswa dari daftar saran terlebih dahulu.');
                searchInput.focus();
            }
        });
    }

    document.addEventListener('click', function (event) {
        if (!picker.contains(event.target)) {
            hideResults();
        }
    });
}

/**
 * Pembatalan pada komponen upload file: mengosongkan pilihan file,
 * menyembunyikan pratinjau, dan mengembalikan tampilan ke kondisi awal.
 * File yang sudah tersimpan di server tidak disentuh.
 */
function initUploadCancellers() {
    function clearPreview(input) {
        const preview = document.querySelector(`[data-upload-preview-for="${input.id}"]`);

        if (preview) {
            if (preview.dataset.objectUrl) {
                URL.revokeObjectURL(preview.dataset.objectUrl);
                delete preview.dataset.objectUrl;
            }
            preview.removeAttribute('src');
            preview.classList.add('hidden');
        }

        const placeholder = document.querySelector(`[data-upload-placeholder-for="${input.id}"]`);
        if (placeholder) {
            placeholder.classList.remove('hidden');
        }

        const status = document.querySelector(`[data-upload-status-for="${input.id}"]`);
        if (status) {
            status.textContent = '';
        }
    }

    function syncUploadState(input) {
        const cancelButton = document.querySelector(`[data-cancel-upload="${input.id}"]`);
        const file = input.files && input.files[0];

        if (!file) {
            if (cancelButton) {
                cancelButton.classList.add('hidden');
            }
            clearPreview(input);
            return;
        }

        if (cancelButton) {
            cancelButton.classList.remove('hidden');
        }

        const preview = document.querySelector(`[data-upload-preview-for="${input.id}"]`);
        if (preview) {
            if (preview.dataset.objectUrl) {
                URL.revokeObjectURL(preview.dataset.objectUrl);
            }
            const url = URL.createObjectURL(file);
            preview.dataset.objectUrl = url;
            preview.src = url;
            preview.classList.remove('hidden');

            const placeholder = document.querySelector(`[data-upload-placeholder-for="${input.id}"]`);
            if (placeholder) {
                placeholder.classList.add('hidden');
            }
        }

        const status = document.querySelector(`[data-upload-status-for="${input.id}"]`);
        if (status) {
            status.textContent = file.name;
        }
    }

    document.querySelectorAll('[data-upload-input]').forEach((input) => {
        input.addEventListener('change', () => syncUploadState(input));
        syncUploadState(input);
    });

    document.querySelectorAll('[data-cancel-upload], [data-cancel-upload-form]').forEach((button) => {
        button.addEventListener('click', () => {
            const targetId = button.dataset.cancelUpload;

            if (targetId) {
                const input = document.getElementById(targetId);

                if (input) {
                    input.value = '';
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }

                return;
            }

            const form = button.closest('form');

            if (!form) {
                return;
            }

            form.reset();
            form.querySelectorAll('[data-upload-input]').forEach((input) => {
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
            form.querySelectorAll('[data-upload-status-for]').forEach((status) => {
                status.textContent = '';
            });
        });
    });
}

/**
 * Aksi massal pada form Input Kehadiran Massal.
 */
function initBulkAttendance() {
    const wrapper = document.querySelector('[data-bulk-attendance]');

    if (! wrapper) {
        return;
    }

    const selectAll = wrapper.querySelector('[data-bulk-select-all]');
    const checkboxes = wrapper.querySelectorAll('[data-bulk-checkbox]');
    const markAllHadirButton = wrapper.querySelector('[data-bulk-mark-all-hadir]');
    const bulkCategorySelect = wrapper.querySelector('[data-bulk-category]');
    const applySelectedButton = wrapper.querySelector('[data-bulk-apply-selected]');

    if (selectAll) {
        selectAll.addEventListener('change', () => {
            checkboxes.forEach((checkbox) => {
                checkbox.checked = selectAll.checked;
            });
        });
    }

    if (markAllHadirButton) {
        markAllHadirButton.addEventListener('click', () => {
            wrapper.querySelectorAll('[data-bulk-category-select]').forEach((select) => {
                select.value = 'Hadir';
            });
        });
    }

    if (applySelectedButton && bulkCategorySelect) {
        applySelectedButton.addEventListener('click', () => {
            if (bulkCategorySelect.value === '') {
                return;
            }

            checkboxes.forEach((checkbox) => {
                if (! checkbox.checked) {
                    return;
                }

                const row = checkbox.closest('tr');
                const select = row ? row.querySelector('[data-bulk-category-select]') : null;

                if (select) {
                    select.value = bulkCategorySelect.value;
                }
            });
        });
    }

    const bulkForm = wrapper.querySelector('[data-bulk-form]');
    let hasUnsavedChanges = false;

    if (bulkForm) {
        bulkForm.addEventListener('input', () => {
            hasUnsavedChanges = true;
        });
        bulkForm.addEventListener('change', () => {
            hasUnsavedChanges = true;
        });
        bulkForm.addEventListener('submit', () => {
            hasUnsavedChanges = false;
        });

        window.addEventListener('beforeunload', (event) => {
            if (hasUnsavedChanges) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
    }

    document.querySelectorAll('[data-bulk-cancel]').forEach((element) => {
        element.addEventListener('click', (event) => {
            if (hasUnsavedChanges && ! confirm('Perubahan yang belum disimpan akan hilang. Tetap batalkan?')) {
                event.preventDefault();
            }
        });
    });
}

/**
 * Autocomplete siswa pada kolom pencarian: mengetik nama menampilkan saran siswa.
 */
function initStudentAutocomplete(input) {
    const endpoint = input.dataset.endpoint;
    const container = input.parentElement;

    if (! endpoint || ! container) {
        return;
    }

    const results = document.createElement('div');
    results.className = 'absolute z-20 mt-1.5 hidden max-h-60 w-full overflow-y-auto rounded-lg border border-line bg-white py-1.5 shadow-panel';
    container.appendChild(results);

    let debounceTimer = null;
    let controller = null;

    function hideResults() {
        results.classList.add('hidden');
        results.innerHTML = '';
    }

    function renderStudents(students) {
        results.innerHTML = '';

        if (! students.length) {
            const message = document.createElement('p');
            message.className = 'px-3.5 py-2.5 text-sm text-muted';
            message.textContent = 'Siswa tidak ditemukan.';
            results.append(message);
            results.classList.remove('hidden');

            return;
        }

        students.forEach((student) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'block w-full px-3.5 py-2.5 text-left text-sm text-ink transition hover:bg-brand-50';

            const name = document.createElement('span');
            name.className = 'font-medium';
            name.textContent = student.full_name;

            const detail = document.createElement('span');
            detail.className = 'block text-xs text-muted';
            detail.textContent = 'NIS ' + student.nis + ' • ' + student.rombel;

            button.append(name, detail);
            button.addEventListener('mousedown', (event) => {
                event.preventDefault();
                input.value = student.full_name;
                hideResults();

                const form = input.closest('form');

                if (form) {
                    form.requestSubmit();
                }
            });

            results.append(button);
        });

        results.classList.remove('hidden');
    }

    input.addEventListener('input', () => {
        const keyword = input.value.trim();

        clearTimeout(debounceTimer);

        if (keyword === '') {
            hideResults();

            return;
        }

        debounceTimer = setTimeout(async () => {
            if (controller) {
                controller.abort();
            }

            controller = new AbortController();

            try {
                const response = await fetch(endpoint + '?q=' + encodeURIComponent(keyword), {
                    headers: { 'Accept': 'application/json' },
                    signal: controller.signal,
                });

                if (! response.ok) {
                    hideResults();

                    return;
                }

                renderStudents(await response.json());
            } catch (error) {
                if (error.name !== 'AbortError') {
                    hideResults();
                }
            }
        }, 300);
    });

    input.addEventListener('blur', () => {
        setTimeout(hideResults, 150);
    });
}

/**
 * Filter langsung: form ter-submit otomatis saat input berubah.
 */
function initLiveFilters() {
    document.querySelectorAll('form[data-live-filter]').forEach((form) => {
        let debounceTimer = null;

        form.querySelectorAll('input, select').forEach((element) => {
            if (element.hasAttribute('data-student-autocomplete')) {
                return;
            }

            element.addEventListener('change', () => {
                form.requestSubmit();
            });

            if (element.type === 'text' || element.type === 'search') {
                element.addEventListener('input', () => {
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(() => {
                        form.requestSubmit();
                    }, 500);
                });
            }
        });
    });
}

/**
 * Penjaga submit ganda: tombol submit dinonaktifkan begitu form mulai
 * dikirim agar tidak terkirim dua kali. Didaftarkan terakhir agar
 * handler yang membatalkan submit (mis. picker siswa) dihormati lebih
 * dulu melalui event.defaultPrevented.
 */
function initSubmitGuards() {
    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (event.defaultPrevented) {
                return;
            }

            form.querySelectorAll('button[type="submit"], button:not([type])').forEach((button) => {
                button.disabled = true;
            });
        });
    });
}

/**
 * Efek HighlightButton pada semua tombol .btn yang sudah ada (landing,
 * login, dan seluruh halaman dashboard): glow blur mengikuti kursor saat
 * hover, border menyala, dan ripple menyebar dari titik klik — sama seperti
 * komponen React di resources/js/components/ui/highlight-button.tsx.
 * Markup tidak diubah bentuknya selain membungkus isi tombol ke dalam
 * span label; perilaku link/form tombol tidak disentuh.
 */
function initHighlightButtons() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    document.querySelectorAll('.btn').forEach((button) => {
        if (button.dataset.highlightButton) {
            return;
        }

        button.dataset.highlightButton = 'true';

        const label = document.createElement('span');
        label.className = 'highlight-button-label';

        while (button.firstChild) {
            label.append(button.firstChild);
        }

        const glow = document.createElement('div');
        glow.className = 'highlight-button-glow';
        glow.setAttribute('aria-hidden', 'true');

        const overlay = document.createElement('div');
        overlay.className = 'highlight-button-overlay';
        overlay.setAttribute('aria-hidden', 'true');

        const ripple = document.createElement('div');
        ripple.className = 'highlight-button-ripple';
        ripple.setAttribute('aria-hidden', 'true');

        button.append(label, glow, overlay, ripple);

        let isClicked = false;

        function positionFromEvent(event) {
            const rect = button.getBoundingClientRect();
            return {
                x: event.clientX - rect.left,
                y: event.clientY - rect.top,
            };
        }

        button.addEventListener('mousemove', (event) => {
            if (isClicked) {
                return;
            }

            const position = positionFromEvent(event);
            glow.style.left = position.x + 'px';
            glow.style.top = position.y + 'px';
        });

        button.addEventListener('mouseenter', () => {
            button.classList.add('is-highlight-hovering');
        });

        button.addEventListener('mouseleave', () => {
            button.classList.remove('is-highlight-hovering');
            ripple.classList.remove('is-active');
            isClicked = false;
        });

        button.addEventListener('click', (event) => {
            const position = positionFromEvent(event);
            ripple.style.left = position.x + 'px';
            ripple.style.top = position.y + 'px';
            ripple.classList.remove('is-active');
            void ripple.offsetWidth;
            ripple.classList.add('is-active');
            isClicked = true;
        });
    });
}

/**
 * Pencarian siswa pada form Tambah Akun Pengguna (role Akun Siswa):
 * mengetik nama/NIS menampilkan hasil dari server, memilih hasil mengisi
 * identitas siswa terpilih yang diambil dari database. Field identitas
 * manual (nama/NIS/rayon) hanya tampil untuk role pengelola.
 */
function initStudentAccountPicker() {
    const roleSelect = document.getElementById('new-user-role');
    const picker = document.getElementById('student-picker-fields');
    const searchInput = document.getElementById('student-search');

    if (! picker || ! searchInput) {
        return;
    }

    const results = document.getElementById('student-search-results');
    const status = document.getElementById('student-search-status');
    const selectedBox = document.getElementById('selected-student');
    const selectedName = document.getElementById('selected-student-name');
    const selectedDetail = document.getElementById('selected-student-detail');
    const clearButton = document.getElementById('clear-student-selection');
    const studentIdInput = document.getElementById('student-id-input');
    const endpoint = searchInput.dataset.endpoint;
    const manualFields = document.querySelectorAll('[data-manual-identity]');

    let debounceTimer = null;
    let controller = null;
    let activeIndex = -1;
    let currentItems = [];

    function syncMode() {
        // Tanpa dropdown role (halaman rayon), mode siswa selalu aktif
        // dan visibilitasnya diatur toggle form tersendiri.
        if (! roleSelect) {
            return;
        }

        const isStudent = roleSelect.value === 'student';
        picker.classList.toggle('hidden', ! isStudent);
        manualFields.forEach((field) => {
            field.classList.toggle('hidden', isStudent);
            field.querySelectorAll('input, select').forEach((input) => {
                input.disabled = isStudent;
            });
        });
    }

    function hideResults() {
        results.classList.add('hidden');
        results.innerHTML = '';
        currentItems = [];
        activeIndex = -1;
    }

    function selectStudent(student) {
        studentIdInput.value = student.id;
        selectedName.textContent = student.full_name;
        selectedDetail.textContent =
            'NIS ' + student.nis
            + ' • Kelas ' + student.class_level
            + ' • ' + student.major + ' ' + student.rombel
            + ' • ' + (student.rayon_name ?? '-');
        searchInput.value = student.full_name;
        selectedBox.classList.remove('hidden');
        selectedBox.classList.add('flex');
        status.textContent = 'Identitas siswa diambil dari data yang dipilih.';
        hideResults();
    }

    function clearSelection() {
        studentIdInput.value = '';
        searchInput.value = '';
        selectedBox.classList.add('hidden');
        selectedBox.classList.remove('flex');
        status.textContent = 'Ketik minimal 2 karakter untuk mencari siswa.';
        hideResults();
        searchInput.focus();
    }

    function renderStudents(students) {
        results.innerHTML = '';
        currentItems = students;

        if (! students.length) {
            const message = document.createElement('p');
            message.className = 'px-3.5 py-2.5 text-sm text-muted';
            message.textContent = 'Siswa tidak ditemukan.';
            results.append(message);
            results.classList.remove('hidden');
            status.textContent = 'Tidak ada siswa yang cocok dengan pencarian.';
            return;
        }

        status.textContent = students.length + ' siswa ditemukan. Pilih salah satu.';
        activeIndex = -1;

        students.forEach((student) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.studentResult = student.id;
            button.className = 'block w-full px-3.5 py-2.5 text-left transition hover:bg-brand-50';
            button.disabled = student.has_account;

            const name = document.createElement('span');
            name.className = 'font-medium text-ink';
            name.textContent = student.full_name;

            const detail = document.createElement('span');
            detail.className = 'block text-xs text-muted';
            detail.textContent =
                'NIS ' + student.nis
                + ' • Kelas ' + student.class_level
                + ' • ' + student.major + ' ' + student.rombel
                + ' • ' + (student.rayon_name ?? '-')
                + (student.has_account ? ' • Sudah memiliki akun' : '');

            button.append(name, detail);
            button.addEventListener('click', () => selectStudent(student));
            results.append(button);
        });

        results.classList.remove('hidden');
    }

    function search() {
        const keyword = searchInput.value.trim();

        if (! endpoint || keyword.length < 2) {
            hideResults();
            status.textContent = keyword === ''
                ? 'Ketik nama atau NIS siswa untuk mencari.'
                : 'Ketik minimal 2 karakter untuk mencari siswa.';
            return;
        }

        if (controller) {
            controller.abort();
        }

        controller = new AbortController();
        status.textContent = 'Mencari siswa...';

        fetch(endpoint + (endpoint.includes('?') ? '&' : '?') + 'q=' + encodeURIComponent(keyword), {
            headers: { 'Accept': 'application/json' },
            signal: controller.signal,
        })
            .then(function (response) {
                return response.json();
            })
            .then(renderStudents)
            .catch(function () {});
    }

    searchInput.addEventListener('input', () => {
        selectedBox.classList.add('hidden');
        selectedBox.classList.remove('flex');
        studentIdInput.value = '';
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(search, 250);
    });

    searchInput.addEventListener('keydown', (event) => {
        const items = Array.from(results.querySelectorAll('[data-student-result]:not([disabled])'));

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            if (! items.length) {
                return;
            }

            event.preventDefault();
            activeIndex = event.key === 'ArrowDown'
                ? Math.min(activeIndex + 1, items.length - 1)
                : Math.max(activeIndex - 1, 0);
            items.forEach((item, itemIndex) => {
                item.classList.toggle('bg-brand-50', itemIndex === activeIndex);
            });
        } else if (event.key === 'Enter' && activeIndex >= 0 && items[activeIndex]) {
            event.preventDefault();
            items[activeIndex].click();
        } else if (event.key === 'Escape') {
            hideResults();
        }
    });

    searchInput.addEventListener('blur', () => {
        setTimeout(hideResults, 150);
    });

    clearButton.addEventListener('click', clearSelection);

    if (roleSelect) {
        roleSelect.addEventListener('change', syncMode);
        syncMode();
    }
}

/**
 * Tombol Tambah Akun Siswa pada halaman rayon membuka/menutup form
 * pembuatan akun siswa inline tanpa berpindah halaman.
 */
function initRayonStudentAccountToggle() {
    const button = document.getElementById('toggle-add-student-account');
    const form = document.getElementById('add-student-account-form');

    if (! button || ! form) {
        return;
    }

    button.addEventListener('click', () => {
        const isHidden = form.classList.toggle('hidden');
        button.setAttribute('aria-expanded', String(! isHidden));
    });
}

function initInteractiveComponents() {
    initStudentAccountPicker();
    initRayonStudentAccountToggle();
    initHighlightButtons();
    initBulkAttendance();
    initLiveFilters();
    document.querySelectorAll('[data-student-autocomplete]').forEach(initStudentAutocomplete);
    initRombelBuilder();
    initUploadCancellers();
    document.querySelectorAll('[data-student-picker]').forEach(initStudentPicker);
    initSubmitGuards();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        renderIcons();
        initInteractiveComponents();
    });
} else {
    renderIcons();
    initInteractiveComponents();
}
