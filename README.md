# TTD Portal Android (starter native UI)

Ứng dụng Android dùng Ionic React + Capacitor. Các màn hình được vẽ bằng component native-style; không nhúng trang Portal và không điều hướng người dùng sang trình duyệt.

## Quan trọng: trạng thái tích hợp với Portal gốc

ZIP `ttd_v0.0.2` hiện có:
- `m/api.php`: một số API dữ liệu chung (đồng bộ, trang chủ, thư, thông báo, chấm công, chat/công việc qua API hiện hữu).
- `m/mod.php` và `m/mod/CONTRACT.md`: hợp đồng JSON cho giao diện native.
- Module native đã có: `exec`, `hr`, `acct`.
- Các module `media`, `cal`, `admin`, `profile`, `lookup`, `dangbo` được khai báo trong router nhưng file module chưa có; cần phát triển backend JSON trước khi chúng xuất hiện trong app.

Do đó đây là **bộ khung GitHub chạy được sau khi nối backend**, không phải APK hoàn chỉnh 100% tính năng Portal. Không được coi các module chưa cài là đã hoạt động.

## Địa chỉ Portal cố định\n\nApp mặc định kết nối `http://ttdn.unaux.com`, được khai báo trong `src/api.ts`. Muốn đổi máy chủ sau này, sửa hằng `portalBase` rồi build APK lại. Địa chỉ máy chủ không phải bí mật và có thể bị trích xuất từ APK.\n\nLưu ý: máy chủ hiện dùng HTTP. Workflow hiện bật `usesCleartextTraffic` để thử kết nối HTTP. **HTTP không mã hóa**: không dùng tài khoản/mật khẩu thật qua mạng công cộng. Đăng nhập bằng cookie PHP từ ứng dụng cũng cần cấu hình CORS và cookie phù hợp; cách triển khai an toàn, ổn định là bật HTTPS trên hosting rồi đổi `portalBase` sang `https://ttdn.unaux.com`.\n\n## Cấu hình

1. Đưa thư mục này lên GitHub.
2. Vào Settings → Secrets and variables → Actions → New repository secret.
3. Tạo `VITE_PORTAL_API` bằng URL gốc Portal, ví dụ `https://portal.example.com` (không thêm `/` cuối).
4. GitHub → Actions → Build Android APK → Run workflow.
5. Tải artifact `ttd-portal-debug-apk`.

## Việc bắt buộc trước khi đăng nhập

App gọi `m/app_auth.php` để tạo phiên PHP dùng chung. Endpoint JSON này **chưa tồn tại trong ZIP gốc** và cần bổ sung vào Portal, dựa trên đúng cơ chế xác thực hiện tại (`includes/auth.php`, `config/db.php`) và phát hành CSRF token an toàn. Không nên tự viết xác thực bằng cách đoán cấu trúc mật khẩu. Sau khi endpoint được triển khai, cần kiểm tra cookie/session giữa Android Capacitor và PHP, CORS/credentials, HTTPS và CSRF.

## Cách mở rộng tính năng

Mỗi module dùng `GET m/mod.php?m=<module>&v=<view>` và `POST m/mod.php?m=<module>&a=<action>`, theo `m/mod/CONTRACT.md` trong Portal gốc. App đã có bộ render cho `stats`, `list`, `table`, `kv`, `text`, `actions`, `form`, `tabs`. Cần bổ sung renderer cho ảnh, upload/download, calendar, rich text, camera/file picker, push notification và cuộc gọi nếu module tương ứng cần.

## Kiến trúc dữ liệu

Không tạo database riêng. Mọi thao tác đọc/ghi phải đi qua API PHP Portal và giữ nguyên kiểm tra quyền ở server. Không đưa thông tin kết nối MySQL hoặc mật khẩu DB vào app/GitHub.
