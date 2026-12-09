# TTD Portal Android — native app starter

Ứng dụng Android được viết bằng Ionic React + Capacitor. Màn hình do app tự vẽ; app không nhúng trang Portal vào WebView và không mở đường dẫn Portal để giả lập chức năng.

## Máy chủ cố định
`http://ttdn.unaux.com` được khai báo trong `src/api.ts`. Không cần GitHub Secret để nhập URL. Đổi URL sau này bằng cách sửa `portalBase` rồi build lại.

> **Cảnh báo bảo mật:** địa chỉ hiện tại là HTTP. Mật khẩu và bearer token gửi qua HTTP có thể bị nghe lén hoặc chiếm quyền. Chỉ thử với tài khoản thử nghiệm; trước khi dùng thật phải bật HTTPS có chứng chỉ hợp lệ và đổi `portalBase` thành `https://ttdn.unaux.com`. Không nhúng mật khẩu MySQL hay thông tin bí mật vào APK.

## Cấu trúc gói
- `src/`: giao diện native và bộ gọi API.
- `.github/workflows/build-apk.yml`: GitHub Actions tự build APK debug.
- `portal-patch/m/`: các tệp PHP cần cài vào thư mục `m/` của Portal để xác thực token native và bật CORS cho Capacitor.
- `portal-patch/README.md`: hướng dẫn cài bản vá Portal.

## Cần làm trước khi đăng nhập
1. Sao lưu Portal.
2. Chép 4 tệp trong `portal-patch/m/` vào thư mục `m/` trên hosting, ghi đè `api.php` và `mod.php`; thêm `app_auth.php`, `native_auth.php`.
3. Đảm bảo MySQL user của Portal có quyền tạo bảng `ttd_mobile_tokens` (bảng tự tạo khi đăng nhập app lần đầu).
4. Đảm bảo hosting hỗ trợ HTTPS và đổi URL trong `src/api.ts` sang HTTPS trước khi dùng tài khoản thật.
5. Test trên staging hoặc tài khoản ít quyền trước. Không gửi mật khẩu thật trong issue/commit/GitHub.

## Chức năng đang được nối
- Trang chủ, danh sách thư, thông báo, chấm công xem, danh bạ, yêu cầu hỗ trợ CNTT: đọc qua các endpoint hiện có trong `m/api.php`.
- Ban Điều hành (`exec`), Nhân sự (`hr`), Kế toán (`acct`): dùng hợp đồng JSON native có sẵn trong `m/mod.php`; hỗ trợ khối `stats`, `list`, `table`, `kv`, `text`, `actions`, `form`, `tabs`.
- Đăng nhập native dùng endpoint `m/app_auth.php`, cấp token ngẫu nhiên 30 ngày; server chỉ lưu SHA-256. Token chỉ giữ trong bộ nhớ app ở bản starter này, nên có thể cần đăng nhập lại sau khi đóng app. Đăng xuất revoke token.
- Các module `media`, `cal`, `admin`, `profile`, `lookup`, `dangbo` được khai báo trong `m/mod.php` nhưng file module tương ứng không có trong ZIP Portal gốc; hiện server trả 501 cho các module này. Cần viết module PHP theo `m/mod/CONTRACT.md`, sao chép đúng bảng/cột, kiểm tra quyền và nghiệp vụ của trang web gốc.
- Upload ảnh, tải tệp native, push notification, cuộc gọi, chat/task hoàn chỉnh, thao tác thư và các form đặc thù chưa được hoàn thiện. Không coi đây là app đã có 100% tính năng.

## Build APK không cần Android Studio
1. Tạo GitHub repository.
2. Upload toàn bộ nội dung thư mục này lên nhánh `main`.
3. Vào **Actions → Build Android APK → Run workflow**.
4. Tải artifact `ttd-portal-debug-apk`.
5. Cài `app-debug.apk` trên thiết bị Android (cho phép cài ứng dụng từ nguồn bạn tin cậy).

Workflow dùng Node.js và Android SDK trên GitHub runner; máy cá nhân không cần Android Studio.

## Kiến trúc dữ liệu
Không có database Android độc lập. Tất cả dữ liệu được đọc/ghi qua PHP Portal và MySQL hiện tại; kiểm tra quyền vẫn phải nằm ở server. Không đưa `config/db.local.php` lên GitHub.
