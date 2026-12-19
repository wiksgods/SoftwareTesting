<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Mã kích hoạt CGV Cinemas</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; background:#0E0F16; color:#E2E8F0; padding:24px;">
    <div style="max-width:520px; margin:0 auto; background:#141620; border-radius:16px; padding:28px; border:1px solid rgba(255,255,255,0.08);">
        <p style="font-weight:800; font-size:18px; color:#FFFFFF; margin:0 0 12px;">CGV CINEMAS</p>
        <p style="font-size:14px; line-height:1.6; margin:0 0 16px;">
            Xin chào <strong>{{ $hoTen }}</strong>,
        </p>
        <p style="font-size:14px; line-height:1.6; margin:0 0 16px;">
            Vui lòng nhập mã OTP gồm 6 chữ số bên dưới để kích hoạt tài khoản hội viên CGV của bạn:
        </p>
        <div style="background:#1B1D27; border-radius:12px; padding:16px; text-align:center; margin:16px 0;">
            <span style="font-size:28px; font-weight:800; letter-spacing:8px; color:#FFFFFF;">{{ $otpCode }}</span>
        </div>
        <p style="font-size:12px; color:#94A3B8; line-height:1.6; margin:0;">
            Mã có hiệu lực trong {{ $expireMinutes }} phút và chỉ sử dụng một lần. Nếu bạn không thực hiện yêu cầu này, hãy bỏ qua email.
        </p>
    </div>
</body>
</html>
