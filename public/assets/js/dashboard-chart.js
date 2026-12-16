/*
 * public/assets/js/dashboard-chart.js
 * Grafik garis aktivitas dokumen (Upload vs Update) per bulan, dibuat dengan React.
 * Tanpa build step: React, ReactDOM, PropTypes, Recharts dan htm dimuat dari CDN
 * di dashboard.php. htm membuat sintaks mirip JSX bisa ditulis langsung di browser.
 *
 * Data diambil dari api/dashboard_activity.php (JSON). Tombol "Export CSV"
 * memanggil endpoint yang sama dengan format=csv.
 */
(function () {
  'use strict';

  var root = document.getElementById('activity-chart');
  if (!root) return;

  // Terjemahan dari PHP (data-i18n). Jika tidak ada, teks asli yang dipakai.
  var I18N = {};
  try { I18N = JSON.parse(root.dataset.i18n || '{}'); } catch (e) { I18N = {}; }
  function T(s) { return I18N[s] || s; }

  // Jika CDN tidak bisa diakses (misal offline), tampilkan pesan, jangan error diam-diam
  if (!window.React || !window.ReactDOM || !window.Recharts || !window.htm) {
    var msg = document.createElement('div');
    msg.className = 'alert alert-warning mb-0';
    msg.textContent = T('Grafik tidak bisa dimuat. Pastikan komputer terhubung ke internet (library React dimuat dari CDN).');
    root.innerHTML = '';
    root.appendChild(msg);
    return;
  }

  var React = window.React;
  var html = window.htm.bind(React.createElement);
  var useState = React.useState;
  var useEffect = React.useEffect;
  var R = window.Recharts;

  var API = root.dataset.api;
  var DOC_URL = root.dataset.docUrl;

  // Warna seri (palet kategorikal tervalidasi: slot 1 biru, slot 2 oranye)
  var SERIES = [
    { key: 'upload', name: T('Upload'), color: '#257de0' },
    { key: 'update', name: T('Update'), color: '#f47230' }
  ];
  var TEXT = '#191919';
  var TEXT_MUTED = '#666666';
  var GRID = '#e6e6e6';
  var MONTHS = I18N.months || ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
                'Agustus', 'September', 'Oktober', 'November', 'Desember'];

  function swatch(color) {
    return html`<span style=${{ display: 'inline-block', width: 10, height: 10, borderRadius: 2,
                                  background: color, marginRight: 6, verticalAlign: 'middle' }}></span>`;
  }

  // Tooltip saat kursor di atas grafik: bulan + jumlah tiap seri (teks hitam, warna hanya di kotak kecil)
  function ChartTooltip(props) {
    if (!props.active || !props.payload || !props.payload.length) return null;
    var row = props.payload[0].payload;
    return html`
      <div class="bg-white border rounded shadow-sm px-2 py-1 small" style=${{ color: TEXT }}>
        <div class="fw-semibold mb-1">${MONTHS[row.month - 1]}</div>
        ${SERIES.map(function (s) {
          return html`<div key=${s.key}>${swatch(s.color)}${s.name}: <strong>${row[s.key]}</strong></div>`;
        })}
        <div class="text-muted mt-1" style=${{ fontSize: '.75rem' }}>${T('Klik untuk melihat daftar dokumen')}</div>
      </div>`;
  }

  // Label nama seri di ujung kanan garis (selain legenda), supaya tidak bergantung pada warna saja
  function endLabel(name) {
    return function (p) {
      if (p.index !== 11) return null;
      return html`<text x=${p.x + 10} y=${p.y} dy="4" fill=${TEXT_MUTED} fontSize="12">${name}</text>`;
    };
  }

  function KindBadge(props) {
    var s = props.kind === 'upload' ? SERIES[0] : SERIES[1];
    return html`<span class="text-nowrap">${swatch(s.color)}${s.name}</span>`;
  }

  function ActivityChart() {
    var _y = useState(Number(root.dataset.year));
    var year = _y[0], setYear = _y[1];
    var _m = useState(0);
    var month = _m[0], setMonth = _m[1];
    var _d = useState(null);
    var data = _d[0], setData = _d[1];
    var _e = useState('');
    var error = _e[0], setError = _e[1];
    var _l = useState(true);
    var loading = _l[0], setLoading = _l[1];

    useEffect(function () {
      var cancelled = false;
      setLoading(true);
      setError('');
      fetch(API + '?year=' + year + '&month=' + month, { credentials: 'same-origin' })
        .then(function (res) {
          if (!res.ok) throw new Error('HTTP ' + res.status);
          return res.json();
        })
        .then(function (json) { if (!cancelled) { setData(json); setLoading(false); } })
        .catch(function () {
          if (!cancelled) { setError(T('Data aktivitas gagal dimuat. Muat ulang halaman.')); setLoading(false); }
        });
      return function () { cancelled = true; };
    }, [year, month]);

    var csvUrl = API + '?format=csv&year=' + year + '&month=' + month;
    var totals = { upload: 0, update: 0 };
    if (data) {
      data.months.forEach(function (m) { totals.upload += m.upload; totals.update += m.update; });
    }

    function onChartClick(e) {
      if (e && e.activeLabel) {
        var idx = data.months.findIndex(function (m) { return m.label === e.activeLabel; });
        if (idx >= 0) setMonth(month === idx + 1 ? 0 : idx + 1);
      }
    }

    var selectedLabel = month && data ? data.months[month - 1].label : null;

    return html`
      <div>
        <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
          <div>
            <label class="form-label small mb-1" for="act-year">${T('Tahun')}</label>
            <select id="act-year" class="form-select form-select-sm" value=${year}
                    onChange=${function (e) { setYear(Number(e.target.value)); setMonth(0); }}>
              ${(data ? data.years : [year]).map(function (y) { return html`<option key=${y} value=${y}>${y}</option>`; })}
            </select>
          </div>
          <div>
            <label class="form-label small mb-1" for="act-month">${T('Bulan')}</label>
            <select id="act-month" class="form-select form-select-sm" value=${month}
                    onChange=${function (e) { setMonth(Number(e.target.value)); }}>
              <option value="0">${T('Semua bulan')}</option>
              ${MONTHS.map(function (m, i) { return html`<option key=${i} value=${i + 1}>${m}</option>`; })}
            </select>
          </div>
          <div class="ms-auto d-flex gap-3 small align-items-center">
            ${SERIES.map(function (s) {
              return html`<span key=${s.key}>${swatch(s.color)}${s.name} ${year}: <strong>${totals[s.key]}</strong></span>`;
            })}
            <a class="btn btn-sm btn-outline-success" href=${csvUrl}>
              <i class="bi bi-filetype-csv"></i> ${T('Export CSV')}
            </a>
          </div>
        </div>

        ${error && html`<div class="alert alert-danger py-2">${error}</div>`}

        <div style=${{ width: '100%', height: 300, opacity: loading ? 0.5 : 1 }}>
          ${data && html`
            <${R.ResponsiveContainer} width="100%" height="100%">
              <${R.LineChart} data=${data.months} margin=${{ top: 10, right: 60, bottom: 0, left: 0 }}
                              onClick=${onChartClick} style=${{ cursor: 'pointer' }}>
                <${R.CartesianGrid} stroke=${GRID} vertical=${false} />
                <${R.XAxis} dataKey="label" tick=${{ fill: TEXT_MUTED, fontSize: 12 }}
                            axisLine=${{ stroke: GRID }} tickLine=${false} />
                <${R.YAxis} allowDecimals=${false} width=${36} tick=${{ fill: TEXT_MUTED, fontSize: 12 }}
                            axisLine=${false} tickLine=${false} />
                <${R.Tooltip} content=${html`<${ChartTooltip} />`}
                              cursor=${{ stroke: TEXT_MUTED, strokeDasharray: '3 3' }} />
                <${R.Legend} verticalAlign="top" align="left" height=${28} iconType="plainline"
                             formatter=${function (v) { return html`<span style=${{ color: TEXT }}>${v}</span>`; }} />
                ${selectedLabel && html`<${R.ReferenceLine} x=${selectedLabel} stroke=${TEXT_MUTED} strokeDasharray="4 4" />`}
                ${SERIES.map(function (s) {
                  return html`<${R.Line} key=${s.key} type="monotone" dataKey=${s.key} name=${s.name}
                                         stroke=${s.color} strokeWidth=${2} isAnimationActive=${false}
                                         dot=${{ r: 4, fill: s.color, stroke: '#fff', strokeWidth: 2 }}
                                         activeDot=${{ r: 6, fill: s.color, stroke: '#fff', strokeWidth: 2 }}
                                         label=${endLabel(s.name)} />`;
                })}
              <//>
            <//>`}
        </div>

        <div class="d-flex justify-content-between align-items-center mt-3 mb-2">
          <span class="fw-semibold">
            ${T('Dokumen yang diupload / diupdate')} · ${month ? MONTHS[month - 1] + ' ' : ''}${year}
          </span>
          ${month > 0 && html`<button class="btn btn-sm btn-link" onClick=${function () { setMonth(0); }}>${T('Tampilkan setahun')}</button>`}
        </div>
        <div class="table-responsive" style=${{ maxHeight: 360, overflowY: 'auto' }}>
          <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light" style=${{ position: 'sticky', top: 0 }}>
              <tr><th>${T('Waktu')}</th><th>${T('Jenis')}</th><th>${T('Dokumen')}</th><th>${T('Versi')}</th><th>${T('Catatan')}</th><th>${T('Oleh')}</th></tr>
            </thead>
            <tbody>
              ${data && data.items.length === 0 && html`
                <tr><td colspan="6" class="text-center text-muted py-3">${T('Tidak ada aktivitas pada periode ini.')}</td></tr>`}
              ${data && data.items.map(function (it, i) {
                return html`
                  <tr key=${i}>
                    <td class="small text-nowrap">${it.at}</td>
                    <td class="small"><${KindBadge} kind=${it.kind} /></td>
                    <td><a href=${DOC_URL + it.document_id}>${it.title}</a>
                      ${it.doc_number && html`<div class="small text-muted">${it.doc_number}</div>`}</td>
                    <td class="small">${it.version ? 'v' + it.version : '-'}</td>
                    <td class="small">${it.note || ''}</td>
                    <td class="small">${it.user || '-'}</td>
                  </tr>`;
              })}
            </tbody>
          </table>
        </div>
        ${data && data.truncated && html`
          <div class="small text-muted mt-2">${T('Hanya 200 aktivitas terbaru yang ditampilkan. Gunakan Export CSV untuk data lengkap.')}</div>`}
      </div>`;
  }

  ReactDOM.createRoot(root).render(html`<${ActivityChart} />`);
})();
