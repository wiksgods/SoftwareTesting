@php
    $suat = $order->suatChieu;
    $phim = $suat?->phim;
    $phong = $suat?->phongChieu;
    $rap = $phong?->rapChieu;
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Xác nhận vé CGV {{ $order->ma_don }}</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; background:#0E0F16; color:#E2E8F0; padding:24px;">
    <div style="max-width:560px; margin:0 auto; background:#141620; border-radius:16px; padding:28px; border:1px solid rgba(255,255,255,0.08);">
        <p style="font-weight:800; font-size:18px; color:#FFFFFF; margin:0 0 8px;">CGV CINEMAS — XÁC NHẬN ĐẶT VÉ</p>
        <p style="font-size:13px; color:#94A3B8; margin:0 0 18px;">
            Cảm ơn <strong>{{ $order->ten_nguoi_giu ?? 'Quý khách' }}</strong> đã đặt vé trực tuyến. Dưới đây là thông tin vé của bạn:
        </p>

        <div style="background:#1B1D27; border-radius:12px; padding:16px; margin-bottom:16px; font-size:13px; line-height:1.7;">
            <div><strong>Mã đơn hàng:</strong> {{ $order->ma_don }}</div>
            <div><strong>Phim:</strong> {{ $phim?->ten_phim ?? 'CGV Cinemas' }} ({{ $phim?->nhan_do_tuoi ?? 'P' }})</div>
            <div><strong>Rạp:</strong> {{ $rap?->ten_rap ?? 'CGV Cinemas' }}</div>
            <div><strong>Phòng chiếu:</strong> {{ $phong?->ten_phong ?? '' }}</div>
            <div><strong>Lịch chiếu:</strong> {{ $suat?->bat_dau?->format('H:i') }} · {{ $suat?->ngay_chieu?->format('d/m/Y') }} ({{ $suat?->dinh_dang_chieu }})</div>
            <div><strong>Ghế:</strong> {{ $order->ghe_tom_tat ?: 'Đơn bắp nước F&B' }}</div>
            @if ($order->ves->isNotEmpty())
                <div><strong>Mã QR từng ghế:</strong>
                    @foreach ($order->ves as $v)
                        {{ $v->ghe?->hang_ghe }}{{ $v->ghe?->so_thu_tu }} ({{ $v->ma_qr }})@if (! $loop->last), @endif
                    @endforeach
                </div>
            @elseif ($order->ma_ve_hien_thi)
                <div><strong>Mã vé QR:</strong> {{ $order->ma_ve_hien_thi }}</div>
            @endif
            <div><strong>Combo:</strong> {{ $order->combo_tom_tat ?: 'Không kèm combo' }}</div>
            <div><strong>Phương thức thanh toán:</strong> {{ $order->phuong_thuc ?: 'Trực tuyến' }}@if ($order->ma_tra_cuu_cong) ({{ $order->ma_tra_cuu_cong }})@endif</div>
            <div><strong>Tổng thanh toán:</strong> {{ \App\Support\CgvFormat::vnd($order->tong_thanh_toan) }}</div>
        </div>

        <p style="margin:0 0 18px;">
            <a href="{{ $ticketsUrl }}" style="display:inline-block; background:#D92D43; color:#FFFFFF; text-decoration:none; padding:10px 18px; border-radius:10px; font-weight:700; font-size:13px;">
                Xem vé &amp; QR từng ghế
            </a>
        </p>

        <p style="font-size:12px; color:#94A3B8; margin:0;">
            Hoặc truy cập: {{ $ticketsUrl }}
        </p>
    </div>
</body>
</html>
