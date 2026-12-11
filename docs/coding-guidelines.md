# Quy tắc coding cho Tử Chiến Clips

Áp dụng cho người và agent. WBS và chỉ đạo mới nhất của chủ dự án quyết định phạm vi; quy tắc này giúp chọn cách làm, không cho phép tự thêm tính năng.

## Nguyên tắc chung

- Ưu tiên code rõ ràng, chạy được và phù hợp quy mô thực tế. Không tạo cấu trúc để dự phòng một nhu cầu chưa tồn tại.
- Đọc code và kiểm tra thay đổi hiện có trước khi sửa. Chỉ sửa các tệp thuộc task; không ghi đè công việc của người khác.
- Đặt tên theo ý nghĩa nghiệp vụ; hàm làm một việc rõ ràng. Tránh sao chép logic khi đã có cách chia sẻ thực sự phù hợp, nhưng không ép các đoạn giống nhau bề ngoài vào cùng một abstraction.
- Không bịa dữ liệu, chức năng, kết quả kiểm thử hay mức độ hoàn thành. Ghi rõ giả định, lỗi và phần chưa kiểm chứng.

## Laravel: chọn layer theo nhu cầu

Theo cách tổ chức của Laravel (MVC), giữ controller tập trung vào HTTP: nhận yêu cầu đã được xác thực, gọi phần xử lý cần thiết và trả response. Model thể hiện dữ liệu, quan hệ và các scope hợp lý. View tập trung hiển thị.

- Việc đọc/ghi đơn giản, ngắn và chỉ dùng một nơi có thể dùng Eloquent trực tiếp; không bắt buộc đi qua service và repository.
- Dùng **service** hoặc action khi có nghiệp vụ nhiều bước, cần phối hợp các thành phần, hoặc cùng một hành vi được dùng ở nhiều nơi. Không tạo service chỉ để chuyển tiếp một lệnh.
- Dùng **repository** khi việc truy xuất đủ phức tạp, lặp lại có ý nghĩa, hoặc cần một ranh giới dữ liệu cụ thể. Repository chịu trách nhiệm truy xuất/lưu dữ liệu; không đặt quy trình nghiệp vụ hay xử lý HTTP vào đó. Không bắt buộc repository cho mọi model hoặc mọi truy vấn.
- Chỉ tạo interface và binding khi có nhu cầu cụ thể, chẳng hạn nhiều implementation hoặc một ranh giới cần thay thế; không tạo interface, base repository và CRUD chung chỉ vì có repository.
- Validate dữ liệu đầu vào bằng cơ chế Laravel phù hợp; Form Request hữu ích khi quy tắc đủ phức tạp hoặc được dùng lại. Dùng cấu hình cho thông tin môi trường, không hardcode bí mật. Xử lý lỗi rõ ràng.
- Tác vụ video dài không nên chặn request; chọn cơ chế chạy nền phù hợp với triển khai MVP và thể hiện trạng thái/lỗi thật. Không tự thêm hạ tầng khi chưa cần.
- Tuân theo version PHP và Laravel được khai báo trong dự án, quy ước có sẵn, và Laravel Pint nếu dự án đã cấu hình. Không giả định hành vi mới của Laravel 12: kiểm tra tài liệu chính thức hoặc code framework khi cần.

Ví dụ: một trang liệt kê clip có thể truy vấn Eloquent trực tiếp. Một luồng xuất video gồm kiểm tra tùy chọn, tạo job và gọi worker có thể cần service/action. Truy vấn clip theo nhiều điều kiện được nhiều luồng sử dụng có thể cần repository. Đây là hướng dẫn lựa chọn, không phải sơ đồ bắt buộc.

## Base và common

- Chỉ tạo **base class** khi có hành vi hoặc hợp đồng chung thực tế, ổn định và kế thừa làm code dễ hiểu hơn; tránh base class rỗng, cây kế thừa sâu và các hook chưa dùng. Ưu tiên composition khi phù hợp.
- Đặt **common/shared** cho thành phần dùng chung thật sự, có trách nhiệm rõ và không phụ thuộc ngược vào một feature cụ thể. Không biến common thành thư mục chứa mọi thứ khó phân loại.
- Để code gần feature sở hữu khi mới có một nơi dùng. Trích xuất khi có nhu cầu rõ ràng; không coi việc lặp vài dòng là lý do duy nhất để tạo abstraction.

## Python worker

- Phân chia theo trách nhiệm hiện có: phát hiện, cắt và preset. Dùng hàm nhỏ, tên rõ, type hints khi hữu ích và `pathlib` cho đường dẫn; không dựng framework hoặc base detector cho một game.
- Gọi chương trình ngoài bằng danh sách đối số, không ghép lệnh shell từ dữ liệu người dùng. Kiểm tra lỗi, trả thông báo hữu ích, không che giấu thất bại.
- Giao tiếp giữa Laravel và worker phải được ghi rõ theo giao diện thực tế đã thống nhất; dữ liệu và điểm số chỉ phản ánh những gì thực sự được phát hiện. Không suy ra 1v4 từ Headshot/Double/Triple khi chưa có bằng chứng.
- Khai báo dependency cần thiết và hướng dẫn chạy. Test logic quan trọng với dữ liệu nhỏ; chỉ nói đã thử video/FFmpeg/OCR thật khi thực sự đã chạy.

## UI và kiểm thử

- Tham khảo bản mẫu Tử Chiến Clips, sáng tạo phù hợp sản phẩm và hỗ trợ cả light/dark. Giữ luồng MVP đơn giản, dễ đọc, dễ thao tác.
- Kiểm thử tương xứng thay đổi: ưu tiên hành vi quan trọng và lỗi thực tế, tránh test chỉ lặp lại implementation. Chạy các lệnh phù hợp có sẵn; báo rõ lệnh, kết quả và giới hạn môi trường.
- Không đưa dữ liệu mẫu, trạng thái giả hay kết quả mock ra như kết quả thật của người dùng.

## Task và PR

- Một task có phạm vi rõ và PR riêng; nêu phụ thuộc PR khác nếu có. Không tự ý commit, push hoặc tạo PR từ workspace dùng chung khi có thể lẫn thay đổi của agent khác; điều phối viên tách và kiểm tra phần việc trước.
- PR viết bằng tiếng Việt, giải thích: mục tiêu và thay đổi; cách hoạt động; vì sao chọn hoặc không chọn layer; cách chạy/kiểm thử, kết quả và hạn chế.
- Giải thích các khái niệm Laravel 12 và Python mới xuất hiện trong task bằng ngôn ngữ dễ hiểu, kèm ví dụ ngắn khi có ích. Không biến PR đơn giản thành bài giảng dài.
- Khi gặp lỗi, xác định nguyên nhân, sửa trong phạm vi, kiểm tra lại và ghi bài học ngắn nếu giúp tránh lỗi lặp lại. Không tự ý thay đổi quy tắc hay mở rộng scope chỉ vì dự đoán rủi ro.
