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
cp .env.example .env
docker compose build
docker compose up
```

Trước khi chạy, sửa mật khẩu MySQL trong `.env` ở thư mục gốc. MySQL và Redis lần lượt mở ở `127.0.0.1:3306` và `127.0.0.1:6379`; phpMyAdmin ở `http://127.0.0.1:8080`, đăng nhập bằng `MYSQL_USER` và `MYSQL_PASSWORD` trong `.env`. Các cổng này chỉ dành cho máy local. MySQL và Redis lưu dữ liệu trong volume `fcut_mysql_data` và `fcut_redis_data`. Thông tin khởi tạo MySQL chỉ được áp dụng khi volume dữ liệu còn mới; đổi mật khẩu trong `.env` sau đó không tự đổi tài khoản đã tạo.

Trong Docker, Laravel dùng MySQL làm database và Redis cho cache và queue. Web chờ MySQL và Redis sẵn sàng trước khi chạy migration. Queue là nơi lưu công việc chờ xử lý; hiện chưa có tiến trình queue worker hay job video, nên công việc đưa vào queue sẽ chưa tự chạy. Chạy không Docker vẫn dùng cấu hình SQLite trong `web/.env.example`.

`web` cài PHP dependencies lúc build từ `web/composer.lock`; package discovery chạy khi container khởi động. HTTP process chạy bằng user không đặc quyền `app`; entrypoint chuẩn bị quyền cho các mount trước khi hạ quyền; việc này có thể thay đổi chủ sở hữu của các thư mục được mount trên máy Linux. `worker` cài dependency Python nếu `worker/requirements-detect.txt` tồn tại và có FFmpeg/Tesseract; worker container hiện chỉ giữ môi trường chạy, chưa chạy pipeline. Compose giữ APP_KEY trong volume `fcut_web_runtime`. Database SQLite cũ trong `web/database` được giữ nguyên nhưng không tự chuyển dữ liệu sang MySQL.

`.dockerignore` loại `.env`, `vendor`, `node_modules`, SQLite runtime, logs và dữ liệu upload khỏi build context. Không đặt secrets vào Dockerfile hoặc commit `.env`; nếu cần biến môi trường khác, cung cấp ở runtime.

## Test thủ công chính (chưa thực hiện)

1. Chạy các lệnh non-Docker ở trên; mong đợi Composer cài dependencies, migration tạo được database và `/` trả trang welcome.
2. Chạy `docker compose build`; mong đợi hai image build được, phụ thuộc được cài từ lockfile trong image, không cần vendor trong checkout.
3. Chạy `docker compose up`, mở `http://127.0.0.1:8000`; mong đợi web container lắng nghe cổng 8000 và hiển thị welcome.
4. Dừng rồi chạy lại Compose; mong đợi APP_KEY và dữ liệu MySQL vẫn được giữ trong volume.
5. Mở `http://127.0.0.1:8080`, đăng nhập bằng tài khoản MySQL trong `.env`; mong đợi thấy database được khai báo trong `MYSQL_DATABASE`.
6. Chạy `docker compose exec redis redis-cli ping`; mong đợi nhận `PONG`. Tạo một khóa thử, khởi động lại Compose và kiểm tra khóa vẫn còn.
7. Chạy `docker compose exec web php artisan migrate:status`; mong đợi các migration đã chạy trên MySQL. Trong phpMyAdmin, kiểm tra các bảng Laravel có trong database.
8. Chạy `docker compose exec web php artisan tinker --execute='Cache::put("fcut-check", "ok", 60); dump(Cache::get("fcut-check")); Cache::forget("fcut-check");'`; mong đợi hiện `ok` và không có lỗi kết nối Redis.
9. Chạy `docker compose exec web php artisan tinker --execute='dump(config("queue.default"));'`; mong đợi hiện `redis`. Queue chưa có worker để xử lý job.

Giới hạn: worker source chưa có trong scaffold này, nên Dockerfile.worker chỉ chuẩn bị môi trường và không xác nhận detector/cutter hoạt động.
