# Agent cho dự án

Các tệp TOML trong thư mục này định nghĩa vai trò Codex dùng lại khi điều phối task: `laravel`, `video_worker`, `giao_dien`, `docker` và `kiem_thu_thu_cong`. Đây là cấu hình vai trò, không phải các agent luôn chạy. Phân công theo task thực tế và phạm vi WBS; không cần dùng tất cả cho mỗi việc.

Mọi agent phải tuân thủ `AGENTS.md`, `docs/coding-guidelines.md` và `docs/workflow.md`. Chủ dự án tự test; agent chỉ chuẩn bị case thủ công, không chạy hoặc viết test tự động. Mỗi task phát triển có PR riêng theo quy trình dự án.
