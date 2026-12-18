# Agent cho dự án

Các tệp TOML trong thư mục này định nghĩa vai trò Codex dùng lại khi điều phối task: `laravel`, `video_worker`, `giao_dien`, `docker` và `kiem_thu_thu_cong`. Đây là cấu hình vai trò, không phải các agent luôn chạy. Phân công theo task thực tế và phạm vi WBS; không cần dùng tất cả cho mỗi việc.

Một agent điều phối nhận yêu cầu, chọn vai trò chuyên môn phù hợp, giao phạm vi không chồng lấn và tổng hợp kết quả để chịu trách nhiệm chung với chủ dự án. Mặc định các agent cùng làm trong một workspace trên branch của task; điều phối viên quản lý branch và dọn branch đã merge khi an toàn. Cách giao việc, theo dõi và xử lý PR được quy định tại `docs/workflow.md`; vai trò chuyên môn không tự mở rộng quyền hoặc thay đổi quy tắc kiểm thử. Nếu môi trường không hỗ trợ tạo agent, điều phối viên thực hiện theo vai trò phù hợp và báo rõ.

Mọi agent phải tuân thủ `AGENTS.md`, `docs/coding-guidelines.md` và `docs/workflow.md`. Chủ dự án tự test; agent chỉ chuẩn bị case thủ công, không chạy hoặc viết test tự động. Mỗi task phát triển có PR riêng theo quy trình dự án.

Skill được chọn theo task và danh sách skill có sẵn trong phiên: `laravel` dùng `laravel-specialist` khi phù hợp; `giao_dien` dùng `ui-ux-pro-max`, thêm `frontend-design` hoặc `ui-styling` khi phù hợp. Chưa có skill chuyên Python/video, Docker hay soạn case thủ công trong danh sách hiện tại, nên các vai trò đó dùng quy tắc dự án và skill liên quan nếu thực sự có. Agent đọc hướng dẫn skill được chọn; chỉ dẫn của chủ dự án, đặc biệt là quy tắc kiểm thử, luôn ưu tiên. Tên skill trong hướng dẫn là chỉ dẫn sử dụng, không cài đặt skill hay đảm bảo skill tồn tại trên máy khác.
