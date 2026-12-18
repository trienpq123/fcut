# Quy tắc coding cho Tử Chiến Clips

Áp dụng cho người và agent. WBS và chỉ đạo mới nhất của chủ dự án quyết định phạm vi; quy tắc này giúp chọn cách làm, không cho phép tự thêm tính năng.

## Nguyên tắc chung

- Ưu tiên code rõ ràng, chạy được và phù hợp quy mô thực tế. Không tạo cấu trúc để dự phòng một nhu cầu chưa tồn tại.
- Đọc code và kiểm tra thay đổi hiện có trước khi sửa. Chỉ sửa các tệp thuộc task; không ghi đè công việc của người khác.
- Đặt tên theo ý nghĩa nghiệp vụ; hàm làm một việc rõ ràng. Tránh sao chép logic khi đã có cách chia sẻ thực sự phù hợp, nhưng không ép các đoạn giống nhau bề ngoài vào cùng một abstraction.
- Không bịa dữ liệu, chức năng, kết quả kiểm thử hay mức độ hoàn thành. Ghi rõ giả định, lỗi và phần chưa kiểm chứng.

## Laravel: chọn layer theo nhu cầu

- Không thêm `declare(strict_types=1);` vào các tệp PHP mới hoặc khi sửa code. Không sửa hàng loạt tệp ngoài phạm vi task chỉ để loại bỏ khai báo đã có.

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

- Chọn cách tổ chức theo **module và hàm**: `detect.py` tìm sự kiện, `cut.py` chấm điểm/cắt, `preset.py` chứa xử lý hiệu ứng. Đây là ranh giới trách nhiệm, không phải yêu cầu tạo class hay layer cho từng thao tác.
- Dùng hàm cho logic ngắn và độc lập. Dùng class hoặc `dataclass` khi cần gom trạng thái/dữ liệu có cấu trúc hoặc hành vi đi cùng nhau; không dùng class chỉ để chứa một hàm. Chỉ tạo base class, interface hoặc module common khi có nhu cầu thực tế theo nguyên tắc chung ở trên.
- Theo quy ước Python: `snake_case` cho tên hàm/biến, `PascalCase` cho class; viết hàm dễ đọc, có type hints hữu ích ở ranh giới và xử lý dữ liệu. Docstring giải thích mục đích hoặc hành vi không hiển nhiên, không lặp lại tên hàm. Dùng `pathlib` cho đường dẫn.
- Ví dụ: `detect_events(video_path)` trả danh sách sự kiện; `cut_clip(video_path, event, output_path)` dùng sự kiện đó để cắt. Đây là ví dụ để hiểu trách nhiệm, không khẳng định chữ ký hiện tại đã như vậy.
- Gọi chương trình ngoài bằng danh sách đối số, không ghép lệnh shell từ dữ liệu người dùng. Kiểm tra lỗi, trả thông báo hữu ích, không che giấu thất bại.
- Giao tiếp giữa Laravel và worker phải được ghi rõ theo giao diện thực tế đã thống nhất: tham số, cấu trúc JSON, đường dẫn đầu ra và cách báo lỗi. Khi dùng JSON trên stdout, đưa chẩn đoán sang stderr và trả mã thoát khác 0 khi lỗi. Dữ liệu và điểm số chỉ phản ánh những gì thực sự được phát hiện; không suy ra 1v4 từ Headshot/Double/Triple khi chưa có bằng chứng.
- Khai báo phiên bản Python được hỗ trợ và dependency thực sự cần, hướng dẫn tạo môi trường ảo và chạy worker; không tự cài thêm công cụ nếu dự án chưa cần. Tách phụ thuộc Python khỏi công cụ hệ thống như FFmpeg và Tesseract trong hướng dẫn.
- Chỉ nói đã thử video/FFmpeg/OCR thật khi thực sự đã chạy. Với mỗi task Python, PR giải thích ngắn luồng dữ liệu, các hàm/thư viện chính và ví dụ cách dùng nếu có.

## UI và kiểm thử

- Tham khảo bản mẫu Tử Chiến Clips, sáng tạo phù hợp sản phẩm và hỗ trợ cả light/dark. Giữ luồng MVP đơn giản, dễ đọc, dễ thao tác.
- Chủ dự án tự kiểm thử: agent không chạy test, không viết test tự động mới. Trong PR, liệt kê các test case thủ công chính với bước thực hiện và kết quả mong đợi để chủ dự án tự kiểm tra. Không khẳng định các case đã đạt khi chưa được kiểm tra.
- Giữ nguyên các test đã có, trừ khi chủ dự án yêu cầu thay đổi. Nếu có kết quả kiểm thử từ trước chỉ đạo này, ghi rõ đó là kết quả trước đó và không thay thế việc chủ dự án tự kiểm thử.
- Không đưa dữ liệu mẫu, trạng thái giả hay kết quả mock ra như kết quả thật của người dùng.

## Task và PR

- Một task có phạm vi rõ và PR riêng; nêu phụ thuộc PR khác nếu có. Không tự ý commit, push hoặc tạo PR từ workspace dùng chung khi có thể lẫn thay đổi của agent khác; điều phối viên tách và kiểm tra phần việc trước.
- PR viết bằng tiếng Việt, giải thích: mục tiêu và thay đổi; cách hoạt động; vì sao chọn hoặc không chọn layer; test case thủ công chính và hạn chế chưa kiểm chứng.
- Giải thích các khái niệm Laravel và Python mới xuất hiện trong task, theo đúng phiên bản được khai báo trong dự án, bằng ngôn ngữ dễ hiểu, kèm ví dụ ngắn khi có ích. Không biến PR đơn giản thành bài giảng dài.
- Khi gặp lỗi, xác định nguyên nhân, sửa trong phạm vi và ghi bài học ngắn nếu giúp tránh lỗi lặp lại; mô tả cách chủ dự án có thể kiểm tra lại. Không tự ý thay đổi quy tắc hay mở rộng scope chỉ vì dự đoán rủi ro.
