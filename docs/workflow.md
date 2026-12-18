# Quy trình làm việc

## Điều phối agent

- Một agent điều phối chịu trách nhiệm nhận yêu cầu từ chủ dự án, xác định phạm vi theo WBS và chọn các agent chuyên môn thực sự cần. Việc nhỏ, độc lập có thể do chính điều phối viên thực hiện; không bắt buộc tạo agent cho mọi task.
- Mặc định dùng một workspace dự án và một branch cho mỗi task; các agent chuyên môn cùng làm trên branch task đó. Điều phối viên quản lý việc checkout, commit và PR; agent không tự chuyển branch trong workspace chung.
- Khi giao việc, điều phối viên nêu rõ mục tiêu, phạm vi và tệp được phép sửa, nguồn tài liệu cần đọc, phụ thuộc, giới hạn kiểm thử và kết quả cần báo. Không giao cùng một tệp cho nhiều agent sửa đồng thời; thống nhất giao diện giữa các phần trước khi triển khai.
- Agent chuyên môn chỉ xử lý phạm vi được giao, giữ nguyên thay đổi và dữ liệu của người khác; báo kết quả, tệp đã sửa, bằng chứng, giới hạn và vấn đề cần quyết định. Nếu bị chặn hoặc cần mở rộng phạm vi, báo điều phối viên thay vì tự giả định.
- Điều phối viên theo dõi các agent đã giao đến khi hoàn tất hoặc báo bị chặn, tổng hợp và rà thay đổi theo yêu cầu ban đầu, xử lý xung đột và báo chủ dự án kết quả cùng phần chưa kiểm chứng. Điều phối viên chịu trách nhiệm kiểm tra phạm vi trước commit và PR; không coi báo cáo của agent là bằng chứng đã kiểm thử.
- Mỗi task có một PR riêng theo quy trình bên dưới. Chủ dự án tự kiểm thử; agent chỉ chuẩn bị các case thủ công, trừ khi chủ dự án cho phép kiểm tra cụ thể. Chỉ merge hoặc triển khai khi có chỉ đạo của chủ dự án. Sau task, dọn container tạm do task tạo khi không còn dùng theo AGENTS.md.

- `main` trên GitHub là nhánh nền đã tích hợp. Thư mục dự án chính theo dõi nhánh này; trước task, kiểm tra Git status và cập nhật bằng fast-forward khi workspace sạch. Không reset hoặc ghi đè code chưa lưu.
- Mỗi task phát triển trên một nhánh riêng tạo từ `main` mới nhất trong workspace hiện có. Các task cần branch khác nhau được thực hiện lần lượt; chỉ dùng worktree riêng khi thật sự cần làm song song, ghi rõ đường dẫn và mục đích, đặt ngoài thư mục dự án chính. Không đụng workspace hay thay đổi của agent khác.
- Đọc AGENTS.md và docs/coding-guidelines.md. Tách phạm vi task; không đưa secrets, dữ liệu người dùng, video, dependencies đã cài hoặc file runtime vào Git.
- Push nhánh task và tạo một PR vào `main`; mô tả thay đổi, cách hoạt động, giải thích phù hợp và các test case thủ công để chủ dự án tự kiểm thử. Agent không chạy test hay tạo test tự động mới theo chỉ đạo hiện tại.
- Xử lý góp ý phù hợp trên cùng PR; chỉ merge khi có chỉ đạo của chủ dự án. Sau merge, điều phối viên kiểm tra PR đã merge, branch không còn thay đổi cần giữ và không có agent đang dùng; cập nhật `main` ở local bằng fast-forward khi an toàn, rồi xóa branch task local và remote đã merge. Nếu không xác nhận được an toàn, giữ nguyên và báo chủ dự án; không xóa cưỡng bức.
- Nếu task đã tạo worktree riêng, kiểm kê thay đổi và dữ liệu trước, chỉ dọn worktree khi không còn được dùng và không chứa dữ liệu cần giữ. Báo đường dẫn nếu chưa thể dọn an toàn.
- Khi thay hoặc dọn workspace, kiểm kê code chưa commit và dữ liệu local trước; sao lưu an toàn, kiểm tra nơi lưu, không dùng xóa cưỡng bức để bỏ qua thay đổi.
