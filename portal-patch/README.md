# Bản vá Portal cho TTD Android native

Đây là các tệp PHP cần chép vào đúng thư mục `m/` trên máy chủ Portal.

## Cài đặt
1. Sao lưu thư mục `m/` hiện tại.
2. Chép `app_auth.php`, `native_auth.php`, `api.php`, `mod.php` trong thư mục này đè lên các tệp cùng tên trên hosting.
3. Kiểm tra PHP syntax và đăng nhập thử bằng tài khoản thử nghiệm.
4. Bảng `ttd_mobile_tokens` được tạo tự động khi người dùng đăng nhập app lần đầu. Tài khoản DB cần quyền CREATE/INSERT/UPDATE/SELECT trên bảng.
5. Không tải `config/db.local.php` hoặc mật khẩu database lên GitHub.

## Bảo mật
- Token ngẫu nhiên 48 byte, chỉ lưu SHA-256 ở database, thời hạn 30 ngày; đăng xuất phải revoke token.
- App gửi token qua `Authorization: Bearer`.
- CORS chỉ cho `capacitor://localhost`, `http://localhost`, `https://localhost`.
- **Bắt buộc triển khai HTTPS trước khi dùng tài khoản thật.** Token bearer và mật khẩu qua HTTP có thể bị nghe lén/chiếm quyền.
- Cần rà soát tương thích với phiên bản PHP/hosting và test trên môi trường staging trước khi chép lên production.
- Nếu hosting chặn DDL, tạo bảng thủ công theo SQL trong `native_auth.php`.

## Module hiện có
`m/mod.php` hiện cho phép `exec`, `hr`, `acct` và khai báo các module `lookup`, `dangbo`, `media`, `cal`, `admin`, `profile`, nhưng các file PHP module tương ứng không có trong gói Portal gốc. Các module chưa có file sẽ trả HTTP 501 cho app. Không thể tự suy ra nghiệp vụ/quyền/bảng của chúng.
