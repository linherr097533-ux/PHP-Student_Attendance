document.addEventListener('DOMContentLoaded', () => {
    // 1. Mobile Navigation Drawer
    const sidebar = document.getElementById('appSidebar');
    const drawerBackdrop = document.getElementById('drawerBackdrop');
    const btnOpenDrawer = document.getElementById('btnOpenDrawer');
    const toggleDrawer = (open) => {
        if (!sidebar || !drawerBackdrop) return;
        sidebar.classList.toggle('open', open);
        drawerBackdrop.classList.toggle('open', open);
    };
    if (btnOpenDrawer) btnOpenDrawer.addEventListener('click', () => toggleDrawer(true));
    if (drawerBackdrop) drawerBackdrop.addEventListener('click', () => toggleDrawer(false));

    // 2. Password Visibility Toggles
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-toggle-password');
            const input = document.getElementById(targetId);
            if (!input) return;
            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            btn.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
            const eyeShow = btn.querySelector('[data-eye="show"]');
            const eyeHide = btn.querySelector('[data-eye="hide"]');
            if (eyeShow && eyeHide) {
                eyeShow.style.display = isPassword ? 'none' : 'inline';
                eyeHide.style.display = isPassword ? 'inline' : 'none';
            }
        });
    });

    // 3. Login Role Selection Cards
    const roleInput = document.getElementById('roleInput');
    const identifierLabel = document.getElementById('identifierLabel');
    const identifierInput = document.getElementById('identifier');
    const roleCards = document.querySelectorAll('[data-role-card]');
    const roleLabels = {
        admin: ['Admin Username', 'e.g. admin'],
        teacher: ['Teacher ID (អត្តលេខគ្រូបង្រៀន)', 'e.g. Teacher'],
        student: ['Student ID (អត្តលេខនិស្សិត)', 'e.g. sala2']
    };
    if (roleInput && roleCards.length > 0) {
        const selectRole = (role) => {
            roleInput.value = role;
            roleCards.forEach((c) => c.classList.toggle('active', c.getAttribute('data-role-card') === role));
            if (identifierLabel && roleLabels[role]) identifierLabel.textContent = roleLabels[role][0];
            if (identifierInput && roleLabels[role]) identifierInput.placeholder = roleLabels[role][1];
        };
        roleCards.forEach((card) => {
            card.addEventListener('click', () => selectRole(card.getAttribute('data-role-card')));
        });
    }

    // 4. Roll-Call Live Counter & Mark All Present (AttendanceActivity parity)
    const counterEl = document.getElementById('rollMarkedCounter');
    const updateRollCounter = () => {
        if (!counterEl) return;
        const rows = document.querySelectorAll('[data-roll-row]');
        let marked = 0;
        rows.forEach((row) => {
            if (row.querySelector('input[type="radio"]:checked')) marked++;
        });
        const dateLabel = counterEl.getAttribute('data-date') || '';
        counterEl.textContent = `${dateLabel} · ${marked}/${rows.length} marked`;
    };
    if (counterEl) {
        document.querySelectorAll('[data-roll-row] input[type="radio"]').forEach((r) => {
            r.addEventListener('change', updateRollCounter);
        });
        updateRollCounter();
    }
    const markAllBtn = document.getElementById('btnMarkAllPresent');
    if (markAllBtn) {
        markAllBtn.addEventListener('click', () => {
            document.querySelectorAll('input[type="radio"][value="present"]').forEach((el) => {
                el.checked = true;
            });
            updateRollCounter();
        });
    }

    // 5. Generic Modal Dialog Controller
    const modal = document.getElementById('detailModal');
    const modalTitle = document.getElementById('detailModalTitle');
    const modalBody = document.getElementById('detailModalBody');
    const closeModal = () => {
        if (modal) modal.classList.remove('open');
    };
    document.querySelectorAll('[data-close-modal]').forEach((el) => el.addEventListener('click', closeModal));
    if (modal) {
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeModal();
        });
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeModal();
    });

    const esc = (v) => String(v ?? '-').replace(/[&<>"']/g, c => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));

    // Student Detail Modal (live API fetch)
    document.querySelectorAll('[data-student-detail]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (!modal || !modalTitle || !modalBody) return;
            const id = btn.getAttribute('data-student-detail');
            modalTitle.textContent = 'Student Details';
            modalBody.innerHTML = '<div class="loading-state"><span class="spinner"></span> Loading student details...</div>';
            modal.classList.add('open');

            try {
                const [stuRes, attRes] = await Promise.all([
                    fetch(`../myapi/students.php?id=${encodeURIComponent(id)}`),
                    fetch(`../myapi/get_student_attendance.php?student_id=${encodeURIComponent(id)}`)
                ]);
                const stuJson = await stuRes.json();
                const attJson = await attRes.json();
                if (!stuRes.ok || !stuJson.success) throw new Error(stuJson.message || 'Failed to load student');

                const s = stuJson.data;
                const sum = attJson.summary || { total: 0, present: 0, late: 0, absent: 0, permission: 0, attendance_rate: 0 };
                const classes = Array.isArray(s.classes) ? s.classes.map(c => `<span class="badge badge-neutral">${esc(c.class_name)}</span>`).join(' ') : '-';

                modalTitle.textContent = `${s.full_name} (${s.student_id})`;
                modalBody.innerHTML = `
                    <div class="grid-2" style="margin-bottom:12px;">
                        <div><strong>Student ID:</strong> ${esc(s.student_id)}</div>
                        <div><strong>Gender:</strong> ${esc(s.gender || '-')}</div>
                        <div><strong>Email:</strong> ${esc(s.email || '-')}</div>
                        <div><strong>Phone:</strong> ${esc(s.phone || '-')}</div>
                        <div><strong>Date of Birth:</strong> ${esc(s.date_of_birth || '-')}</div>
                        <div><strong>Address:</strong> ${esc(s.address || '-')}</div>
                    </div>
                    <div style="margin-bottom:14px;"><strong>Enrolled Classes:</strong><div style="margin-top:6px; display:flex; flex-wrap:wrap; gap:6px;">${classes || '<span class="muted">None</span>'}</div></div>
                    <div class="card" style="background:var(--color-bg); margin-bottom:12px;">
                        <strong>Attendance Summary (${Number(sum.attendance_rate).toFixed(1)}%)</strong>
                        <div class="legend-row" style="margin-top:8px;">
                            <span class="badge badge-present">Present: ${sum.present}</span>
                            <span class="badge badge-late">Late: ${sum.late}</span>
                            <span class="badge badge-absent">Absent: ${sum.absent}</span>
                            <span class="badge badge-permission">Permission: ${sum.permission}</span>
                            <span class="badge badge-neutral">Total: ${sum.total}</span>
                        </div>
                    </div>
                    <div style="display:flex; gap:8px; justify-content:flex-end;">
                        <a class="btn btn-teal btn-sm" href="attendance_history.php?student_id=${encodeURIComponent(s.id)}">Full Attendance History</a>
                        <a class="btn btn-primary btn-sm" href="students.php?edit=${encodeURIComponent(s.id)}">Edit Student</a>
                    </div>
                `;
            } catch (err) {
                modalBody.innerHTML = `<div class="alert alert-error">${esc(err.message)}</div>`;
            }
        });
    });

    // Teacher Detail Modal (live API fetch)
    document.querySelectorAll('[data-teacher-detail]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (!modal || !modalTitle || !modalBody) return;
            const id = btn.getAttribute('data-teacher-detail');
            modalTitle.textContent = 'Teacher Details';
            modalBody.innerHTML = '<div class="loading-state"><span class="spinner"></span> Loading teacher details...</div>';
            modal.classList.add('open');

            try {
                const res = await fetch(`../myapi/teachers.php?id=${encodeURIComponent(id)}`);
                const json = await res.json();
                if (!res.ok || !json.success) throw new Error(json.message || 'Failed to load teacher');

                const t = json.data;
                const clsList = Array.isArray(t.classes) && t.classes.length
                    ? t.classes.map(c => `<li><strong>${esc(c.class_name)}</strong>${c.subject_name ? ' — ' + esc(c.subject_name) : ''} (<a href="attendance.php?class_id=${encodeURIComponent(c.id)}">Take Attendance</a>)</li>`).join('')
                    : '<li class="muted">No classes assigned yet.</li>';

                modalTitle.textContent = `${t.full_name} (${t.teacher_id})`;
                modalBody.innerHTML = `
                    <div class="grid-2" style="margin-bottom:12px;">
                        <div><strong>Teacher ID:</strong> ${esc(t.teacher_id)}</div>
                        <div><strong>Department:</strong> ${esc(t.department || '-')}</div>
                        <div><strong>Email:</strong> ${esc(t.email || '-')}</div>
                        <div><strong>Phone:</strong> ${esc(t.phone || '-')}</div>
                    </div>
                    <div><strong>Assigned Classes & Subjects:</strong><ul style="margin-top:8px; padding-left:20px;">${clsList}</ul></div>
                    <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:14px;">
                        <a class="btn btn-primary btn-sm" href="teachers.php?edit=${encodeURIComponent(t.id)}">Edit Teacher</a>
                    </div>
                `;
            } catch (err) {
                modalBody.innerHTML = `<div class="alert alert-error">${esc(err.message)}</div>`;
            }
        });
    });

    // 6. Live Dashboard / Reports Chart Loader (connected to ../myapi/reports.php)
    const dashboardChartFilter = document.getElementById('dashboardClassFilter');
    const reportPeriodSelect = document.getElementById('reportPeriodGranularity');
    let latestReportData = null;

    const renderTrendChart = () => {
        const monthlyBarsEl = document.getElementById('chartMonthlyBars');
        if (!monthlyBarsEl || !latestReportData || !window.AttendanceCharts) return;
        const granularity = reportPeriodSelect ? reportPeriodSelect.value : 'monthly';
        const periodMap = {
            daily: { rows: latestReportData.daily || [], key: 'day', empty: 'No daily attendance data yet.' },
            weekly: { rows: latestReportData.weekly || [], key: 'week', empty: 'No weekly attendance data yet.' },
            monthly: { rows: latestReportData.monthly || [], key: 'month', empty: 'No monthly attendance data yet.' },
        };
        const cfg = periodMap[granularity] || periodMap.monthly;
        window.AttendanceCharts.renderStackedBars(monthlyBarsEl, cfg.rows, cfg.key, cfg.empty);
    };

    if (reportPeriodSelect) {
        reportPeriodSelect.addEventListener('change', renderTrendChart);
    }

    const loadChartsFromApi = async (params) => {
        const donutEl = document.getElementById('chartDonut');
        const classBarsEl = document.getElementById('chartClassBars');
        const monthlyBarsEl = document.getElementById('chartMonthlyBars');
        if (!donutEl && !classBarsEl && !monthlyBarsEl) return;

        if (donutEl) donutEl.innerHTML = '<div class="loading-state"><span class="spinner"></span> Loading...</div>';
        if (monthlyBarsEl) monthlyBarsEl.innerHTML = '<div class="loading-state"><span class="spinner"></span> Loading...</div>';
        if (classBarsEl) classBarsEl.innerHTML = '<div class="loading-state"><span class="spinner"></span> Loading...</div>';

        try {
            const qs = new URLSearchParams(params || {}).toString();
            const res = await fetch(`../myapi/reports.php${qs ? '?' + qs : ''}`);
            const json = await res.json();
            if (!res.ok || !json.success) throw new Error(json.message || 'Unable to load chart data');

            latestReportData = json.data || {};
            if (window.AttendanceCharts) {
                if (donutEl) window.AttendanceCharts.renderDonut(donutEl, latestReportData.overview || {});
                renderTrendChart();
                if (classBarsEl) window.AttendanceCharts.renderStackedBars(classBarsEl, latestReportData.classes || [], 'class_name', 'No class attendance data yet.');
            }
        } catch (err) {
            const msg = `<div class="alert alert-error">${esc(err.message)}</div>`;
            if (donutEl) donutEl.innerHTML = msg;
            if (monthlyBarsEl) monthlyBarsEl.innerHTML = msg;
            if (classBarsEl) classBarsEl.innerHTML = msg;
        }
    };

    if (document.getElementById('chartDonut')) {
        const initForm = document.getElementById('reportsFilterForm');
        const initialParams = {};
        if (initForm) {
            new FormData(initForm).forEach((v, k) => {
                if (String(v).trim() !== '' && String(v) !== '0') initialParams[k] = v;
            });
        }
        loadChartsFromApi(initialParams);
    }

    if (dashboardChartFilter) {
        dashboardChartFilter.addEventListener('change', () => {
            const cid = dashboardChartFilter.value;
            loadChartsFromApi(cid && cid !== '0' ? { class_id: cid } : {});
        });
    }
});
