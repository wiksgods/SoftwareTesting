<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Đặt lại mật khẩu CGV Cinemas</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; background:#0E0F16; color:#E2E8F0; padding:24px;">
    <div style="max-width:520px; margin:0 auto; background:#141620; border-radius:16px; padding:28px; border:1px solid rgba(255,255,255,0.08);">
        <p style="font-weight:800; font-size:18px; color:#FFFFFF; margin:0 0 12px;">CGV CINEMAS</p>
        <p style="font-size:14px; line-height:1.6; margin:0 0 16px;">
            Xin chào <strong>{{ $hoTen }}</strong>,
        </p>
        <p style="font-size:14px; line-height:1.6; margin:0 0 16px;">
            Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản CGV của bạn. Bấm vào nút bên dưới để tạo mật khẩu mới:
        </p>
        <div style="margin:20px 0;">
            <a href="{{ $resetUrl }}" style="display:inline-block; background:#D92D43; color:#FFFFFF; text-decoration:none; font-weight:700; font-size:14px; padding:12px 20px; border-radius:10px;">
                Đặt lại mật khẩu
            </a>
        </div>
        <p style="font-size:12px; color:#94A3B8; line-height:1.6; margin:0 0 8px;">
            Hoặc mở liên kết: <br />
            <span style="color:#E2E8F0; word-break:break-all;">{{ $resetUrl }}</span>
        </p>
        <p style="font-size:12px; color:#94A3B8; line-height:1.6; margin:0;">
            Liên kết có hiệu lực trong {{ $expireMinutes }} phút và chỉ sử dụng một lần.
        </p>
    </div>
</body>
</html>
