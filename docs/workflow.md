# Quy trình làm việc

- `main` trên GitHub là nhánh nền đã tích hợp. Thư mục dự án chính theo dõi nhánh này; trước task, kiểm tra Git status và cập nhật bằng fast-forward khi workspace sạch. Không reset hoặc ghi đè code chưa lưu.
- Mỗi task phát triển trên một nhánh riêng tạo từ `main` mới nhất. Nếu cần Orca worktree, đặt nó **ngoài thư mục dự án chính**; không tạo checkout lồng trong repo. Không đụng workspace hay thay đổi của agent khác.
- Đọc AGENTS.md và docs/coding-guidelines.md. Tách phạm vi task; không đưa secrets, dữ liệu người dùng, video, dependencies đã cài hoặc file runtime vào Git.
- Push nhánh task và tạo một PR vào `main`; mô tả thay đổi, cách hoạt động, giải thích phù hợp và các test case thủ công để chủ dự án tự kiểm thử. Agent không chạy test hay tạo test tự động mới theo chỉ đạo hiện tại.
- Xử lý góp ý phù hợp trên cùng PR; chỉ merge khi có chỉ đạo của chủ dự án. Sau merge, cập nhật `main` ở local bằng fast-forward khi không ghi đè công việc đang dở.
- Khi thay hoặc dọn workspace, kiểm kê code chưa commit và dữ liệu local trước; sao lưu an toàn, kiểm tra nơi lưu, không dùng xóa cưỡng bức để bỏ qua thay đổi.
