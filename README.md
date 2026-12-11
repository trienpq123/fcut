# Tử Chiến Clips — task 0.1 scaffold

Đây là scaffold độc lập của task khởi tạo, không chứa code tính năng. Laravel nằm trong `web/`; `worker/` và `uploads/` là thư mục placeholder; `vendor/`, `node_modules/`, file `.env`, database runtime và tài liệu thiết kế không được đưa vào bản scaffold. PHPUnit config và test files không nằm trong scaffold; các bước kiểm tra thủ công được liệt kê bên dưới.

## Chạy không Docker

Yêu cầu PHP 8.2+, Composer và SQLite extension:

```sh
cd web
cp .env.example .env
composer install
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

Mở `http://127.0.0.1:8000`; route `/` chỉ là welcome scaffold. Không có tài khoản, upload hay worker integration trong task này.

## Chạy Docker

Yêu cầu Docker Engine và Docker Compose v2:

```sh
docker compose build
docker compose up
```

`web` cài PHP dependencies lúc build từ `web/composer.lock`; package discovery chạy khi container khởi động. HTTP process chạy bằng user không đặc quyền `app`; entrypoint chuẩn bị quyền cho các mount trước khi hạ quyền; việc này có thể thay đổi chủ sở hữu của các thư mục được mount trên máy Linux. `worker` cài dependency Python nếu `worker/requirements-detect.txt` tồn tại và có FFmpeg/Tesseract; worker container hiện chỉ giữ môi trường chạy, chưa chạy pipeline. Compose giữ APP_KEY trong volume `fcut_web_runtime` và giữ SQLite trong `web/database`, nên restart không sinh key mới và không mất database; có thể xóa volume/database thủ công nếu muốn reset.

`.dockerignore` loại `.env`, `vendor`, `node_modules`, SQLite runtime, logs và dữ liệu upload khỏi build context. Không đặt secrets vào Dockerfile hoặc commit `.env`; nếu cần biến môi trường khác, cung cấp ở runtime.

## Test thủ công chính (chưa thực hiện)

1. Chạy các lệnh non-Docker ở trên; mong đợi Composer cài dependencies, migration tạo được database và `/` trả trang welcome.
2. Chạy `docker compose build`; mong đợi hai image build được, phụ thuộc được cài từ lockfile trong image, không cần vendor trong checkout.
3. Chạy `docker compose up`, mở `http://127.0.0.1:8000`; mong đợi web container lắng nghe cổng 8000 và hiển thị welcome.
4. Dừng rồi chạy lại Compose; mong đợi APP_KEY và dữ liệu SQLite vẫn được giữ trong volume/bind mount.

Giới hạn: worker source chưa có trong scaffold này, nên Dockerfile.worker chỉ chuẩn bị môi trường và không xác nhận detector/cutter hoạt động.
