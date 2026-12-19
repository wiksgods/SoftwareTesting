{{-- Trình in phiếu nhận Bắp Nước (F&B) khổ nhiệt K80 (80mm) tách biệt khỏi giao diện web --}}
@once
@push('scripts')
<script>
window.cgvPrintFbReceipt = function (receipt) {
    if (!receipt || !Array.isArray(receipt.items) || receipt.items.length === 0) {
        window.cgvToast?.('Chưa có combo bắp nước nào để in phiếu F&B.', 'warning');
        return false;
    }

    const esc = (str) => String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    const fmtVnd = (n) => Number(n || 0).toLocaleString('vi-VN') + ' đ';

    const itemsRows = receipt.items.map((item) => `
        <tr>
            <td class="item-name">${esc(item.name)}</td>
            <td class="num">${Number(item.qty || 0)}</td>
            <td class="num">${fmtVnd(item.unitPrice)}</td>
            <td class="num bold">${fmtVnd(item.subtotal)}</td>
        </tr>
    `).join('');

    const isPaid = Boolean(receipt.paid);
    const statusText = isPaid ? 'ĐÃ THANH TOÁN' : 'PHIẾU NHÁP — CHƯA THU TIỀN';
    const pickupCode = receipt.pickupCode || (isPaid ? (receipt.orderId || '#FB') : 'NHÁP');

    const movieMeta = receipt.movieLine
        ? `<div class="meta-row"><span>Suất / Ghế:</span><strong>${esc(receipt.movieLine)}</strong></div>`
        : '';

    const qrBlock = receipt.qrSvg
        ? `<div class="qr-box">${receipt.qrSvg}<div class="qr-code-text">${esc(pickupCode)}</div></div>`
        : `<div class="pickup-banner">${esc(pickupCode)}</div>`;

    const html = `<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8" />
<title>Phiếu F&amp;B ${esc(pickupCode)} — CGV Cinemas</title>
<style>
    @page { size: 80mm auto; margin: 4mm; }
    * { box-sizing: border-box; }
    body {
        margin: 0;
        padding: 0;
        width: 72mm;
        font-family: 'Segoe UI', Arial, sans-serif;
        color: #111;
        font-size: 11px;
        line-height: 1.4;
        background: #fff;
    }
    .receipt { width: 100%; padding: 2mm 0; }
    .center { text-align: center; }
    .brand { font-size: 16px; font-weight: 900; letter-spacing: 0.08em; }
    .cinema { font-size: 11px; font-weight: 600; margin-top: 2px; }
    .doc-title {
        margin: 8px 0 6px;
        padding: 4px 0;
        border-top: 1px dashed #222;
        border-bottom: 1px dashed #222;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 0.04em;
    }
    .status-badge {
        display: inline-block;
        margin: 4px 0 6px;
        padding: 2px 8px;
        border: 1.5px solid #111;
        border-radius: 3px;
        font-size: 10px;
        font-weight: 800;
        letter-spacing: 0.04em;
    }
    .meta { margin: 6px 0; font-size: 10.5px; }
    .meta-row { display: flex; justify-content: space-between; gap: 8px; margin-bottom: 2px; }
    .meta-row span { color: #444; }
    .meta-row strong { text-align: right; }
    .divider { border-top: 1px dashed #222; margin: 7px 0; }
    table { width: 100%; border-collapse: collapse; font-size: 10.5px; }
    th {
        text-align: left;
        border-bottom: 1px solid #222;
        padding: 3px 2px;
        font-size: 10px;
        font-weight: 700;
    }
    td { padding: 4px 2px; vertical-align: top; border-bottom: 1px dotted #ccc; }
    th.num, td.num { text-align: right; white-space: nowrap; }
    td.item-name { padding-right: 4px; font-weight: 600; }
    .bold { font-weight: 700; }
    .total-row {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        margin-top: 6px;
        font-size: 13px;
        font-weight: 900;
    }
    .pay-row {
        display: flex;
        justify-content: space-between;
        font-size: 10.5px;
        margin-top: 3px;
    }
    .qr-box { text-align: center; margin: 10px 0 6px; }
    .qr-box svg { width: 112px; height: 112px; display: inline-block; }
    .qr-code-text { font-size: 15px; font-weight: 900; letter-spacing: 0.08em; margin-top: 4px; }
    .pickup-banner {
        text-align: center;
        font-size: 18px;
        font-weight: 900;
        letter-spacing: 0.08em;
        margin: 8px 0;
        padding: 5px;
        border: 1.5px dashed #111;
    }
    .footer {
        text-align: center;
        font-size: 9.5px;
        color: #333;
        margin-top: 8px;
        padding-top: 6px;
        border-top: 1px dashed #222;
    }
</style>
</head>
<body>
<div class="receipt">
    <div class="center">
        <div class="brand">CGV CINEMAS</div>
        <div class="cinema">${esc(receipt.cinemaName || 'CGV Hùng Vương Plaza')}</div>
        <div class="doc-title">PHIẾU NHẬN BẮP NƯỚC (F&amp;B)</div>
        <div class="status-badge">${esc(statusText)}</div>
    </div>

    <div class="meta">
        <div class="meta-row"><span>Mã phiếu F&amp;B:</span><strong>${esc(pickupCode)}</strong></div>
        <div class="meta-row"><span>Mã hóa đơn:</span><strong>${esc(receipt.orderId || 'Chưa lập hóa đơn')}</strong></div>
        <div class="meta-row"><span>Thời gian:</span><strong>${esc(receipt.createdAt || '')}</strong></div>
        <div class="meta-row"><span>Thu ngân:</span><strong>${esc(receipt.staffName || 'Nhân viên quầy')}</strong></div>
        ${movieMeta}
    </div>

    <div class="divider"></div>

    <table>
        <thead>
            <tr>
                <th>Combo</th>
                <th class="num">SL</th>
                <th class="num">Đơn giá</th>
                <th class="num">T.Tiền</th>
            </tr>
        </thead>
        <tbody>
            ${itemsRows}
        </tbody>
    </table>

    <div class="total-row">
        <span>TỔNG BẮP NƯỚC</span>
        <span>${fmtVnd(receipt.total)}</span>
    </div>
    <div class="pay-row">
        <span>Thanh toán:</span>
        <strong>${esc(receipt.paymentMethod || 'Tiền mặt tại quầy F&B')}</strong>
    </div>

    ${qrBlock}

    <div class="footer">
        Vui lòng xuất trình phiếu này tại Quầy Bắp Nước để nhận combo.<br />
        Cảm ơn Quý khách đã sử dụng dịch vụ CGV Cinemas!
    </div>
</div>
</body>
</html>`;

    const existingFrame = document.getElementById('cgv-fb-print-iframe');
    if (existingFrame) existingFrame.remove();

    const iframe = document.createElement('iframe');
    iframe.id = 'cgv-fb-print-iframe';
    iframe.style.position = 'fixed';
    iframe.style.right = '0';
    iframe.style.bottom = '0';
    iframe.style.width = '0';
    iframe.style.height = '0';
    iframe.style.border = '0';
    iframe.style.visibility = 'hidden';
    document.body.appendChild(iframe);

    const doc = iframe.contentWindow?.document;
    if (!doc) {
        window.cgvToast?.('Không khởi tạo được khung in phiếu F&B.', 'error');
        return false;
    }

    doc.open();
    doc.write(html);
    doc.close();

    window.cgvToast?.(`Đang mở bản in phiếu F&B (${pickupCode})...`, 'success');

    setTimeout(() => {
        try {
            iframe.contentWindow.focus();
            iframe.contentWindow.print();
        } finally {
            setTimeout(() => iframe.remove(), 2000);
        }
    }, 150);

    return true;
};
</script>
@endpush
@endonce
