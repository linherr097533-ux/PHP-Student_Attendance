/**
 * Zero-dependency SVG charts using Android color palette:
 * Present #1B6B3A, Late #A04A00, Absent #C62828, Permission #1565C0, Primary #276F27
 */
window.AttendanceCharts = (function () {
    const COLORS = {
        present: '#1B6B3A',
        late: '#A04A00',
        absent: '#C62828',
        permission: '#1565C0',
        primary: '#276F27',
        track: '#E6E9F0'
    };

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[c]));
    }

    function renderDonut(container, summary) {
        if (!container) return;
        const total = Number(summary?.total || 0);
        if (total <= 0) {
            container.innerHTML = '<div class="empty-state">No attendance records available for chart display.</div>';
            return;
        }

        const segments = [
            { key: 'present', label: 'Present', value: Number(summary.present || 0), color: COLORS.present },
            { key: 'late', label: 'Late', value: Number(summary.late || 0), color: COLORS.late },
            { key: 'absent', label: 'Absent', value: Number(summary.absent || 0), color: COLORS.absent },
            { key: 'permission', label: 'Permission', value: Number(summary.permission || 0), color: COLORS.permission }
        ];

        const r = 56;
        const c = 2 * Math.PI * r;
        let offset = 0;
        let arcs = '';

        segments.forEach(seg => {
            if (seg.value <= 0) return;
            const len = (seg.value / total) * c;
            arcs += `<circle cx="80" cy="80" r="${r}" fill="none" stroke="${seg.color}" stroke-width="20"
                stroke-dasharray="${len.toFixed(2)} ${(c - len).toFixed(2)}"
                stroke-dashoffset="${(-offset).toFixed(2)}"
                transform="rotate(-90 80 80)"><title>${esc(seg.label)}: ${seg.value}</title></circle>`;
            offset += len;
        });

        const rate = Number(summary.attendance_rate || 0).toFixed(1);
        const legend = segments.map(s => `
            <div class="legend-item">
                <span class="legend-dot" style="background:${s.color}"></span>
                <span>${esc(s.label)}: <strong>${s.value}</strong></span>
            </div>
        `).join('');

        container.innerHTML = `
            <div style="display:flex; flex-direction:column; align-items:center; width:100%;">
                <svg width="160" height="160" viewBox="0 0 160 160" role="img" aria-label="Attendance status breakdown">
                    <circle cx="80" cy="80" r="${r}" fill="none" stroke="${COLORS.track}" stroke-width="20"></circle>
                    ${arcs}
                    <text x="80" y="77" text-anchor="middle" font-size="22" font-weight="800" fill="${COLORS.primary}">${rate}%</text>
                    <text x="80" y="96" text-anchor="middle" font-size="11" font-weight="600" fill="#64748B">${total} records</text>
                </svg>
                <div class="legend-row" style="justify-content:center; margin-top:12px;">${legend}</div>
            </div>
        `;
    }

    function renderStackedBars(container, items, labelKey, emptyMsg) {
        if (!container) return;
        if (!Array.isArray(items) || items.length === 0) {
            container.innerHTML = `<div class="empty-state">${esc(emptyMsg || 'No chart data available.')}</div>`;
            return;
        }

        const rows = items.slice(0, 8).map(item => {
            const total = Math.max(1, Number(item.total || 0));
            const p = Number(item.present || 0);
            const l = Number(item.late || 0);
            const a = Number(item.absent || 0);
            const e = Number(item.permission || 0);
            const rate = Number(item.attendance_rate || 0).toFixed(1);
            const label = String(item[labelKey] || '-');

            return `
                <div style="margin-bottom:12px;">
                    <div style="display:flex; justify-content:space-between; font-size:13px; font-weight:600; margin-bottom:5px;">
                        <span>${esc(label)}</span>
                        <span style="color:${COLORS.primary}">${rate}% <span class="muted">(${p}P / ${l}L / ${a}A / ${e}E)</span></span>
                    </div>
                    <div style="display:flex; height:12px; border-radius:999px; overflow:hidden; background:${COLORS.track};">
                        ${p > 0 ? `<div style="width:${(p / total * 100).toFixed(2)}%; background:${COLORS.present};" title="Present: ${p}"></div>` : ''}
                        ${l > 0 ? `<div style="width:${(l / total * 100).toFixed(2)}%; background:${COLORS.late};" title="Late: ${l}"></div>` : ''}
                        ${a > 0 ? `<div style="width:${(a / total * 100).toFixed(2)}%; background:${COLORS.absent};" title="Absent: ${a}"></div>` : ''}
                        ${e > 0 ? `<div style="width:${(e / total * 100).toFixed(2)}%; background:${COLORS.permission};" title="Permission: ${e}"></div>` : ''}
                    </div>
                </div>
            `;
        }).join('');

        container.innerHTML = `<div style="width:100%;">${rows}</div>`;
    }

    return { renderDonut, renderStackedBars };
})();
