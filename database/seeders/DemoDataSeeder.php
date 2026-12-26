<?php

namespace Database\Seeders;

use App\Enums\BorrowingRequestStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Book;
use App\Models\BorrowingRequest;
use App\Models\BorrowingRequestItem;
use App\Models\Category;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        // 1. إنشاء 10 مستعيرين بأرصدة متنوعة
        $borrowersData = [
            ['name' => 'أحمد المحمد', 'phone' => '0911111101', 'balance' => 85000],
            ['name' => 'سارة العلي', 'phone' => '0911111102', 'balance' => 60000],
            ['name' => 'عمر الخطيب', 'phone' => '0911111103', 'balance' => 120000],
            ['name' => 'ليلى حسن', 'phone' => '0911111104', 'balance' => 45000],
            ['name' => 'خالد منصور', 'phone' => '0911111105', 'balance' => 30000],
            ['name' => 'نور الهدى', 'phone' => '0911111106', 'balance' => 95000],
            ['name' => 'طارق الشامي', 'phone' => '0911111107', 'balance' => 15000],
            ['name' => 'رنا إبراهيم', 'phone' => '0911111108', 'balance' => 70000],
            ['name' => 'كريم السعيد', 'phone' => '0911111109', 'balance' => 50000],
            ['name' => 'دانا يوسف', 'phone' => '0911111110', 'balance' => 40000],
        ];

        $borrowers = [];
        foreach ($borrowersData as $data) {
            $borrowers[] = User::firstOrCreate(
                ['phone' => $data['phone']],
                [
                    'name' => $data['name'],
                    'password' => Hash::make('12345678'),
                    'role' => UserRole::Borrower,
                    'balance' => $data['balance'],
                    'preferred_language' => 'ar',
                ]
            );
        }

        // 2. إنشاء 5 تصنيفات وتوزيع أعداد مختلفة من الكتب لكل تصنيف (المجموع 18 كتاب)
        $catalog = [
            'برمجة وتقنية' => [
                ['title' => 'تعلم Laravel من الصفر', 'author' => 'محمد الكلجي', 'qty' => 7, 'price' => 15000, 'desc' => 'دليل عملي شامل لبناء تطبيقات الـ API باستخدام Laravel.'],
                ['title' => 'أساسيات قواعد البيانات SQL', 'author' => 'سامر الحلبي', 'qty' => 5, 'price' => 12000, 'desc' => 'تصميم الجداول والاستعلامات المتقدمة وتحسين الأداء.'],
                ['title' => 'تطوير تطبيقات Flutter', 'author' => 'زياد العبدالله', 'qty' => 6, 'price' => 18000, 'desc' => 'بناء واجهات موبايل احترافية وربطها مع الخوادم.'],
                ['title' => 'الخوارزميات وهياكل البيانات', 'author' => 'باسل نجار', 'qty' => 4, 'price' => 20000, 'desc' => 'شرح مبسط لأهم الخوارزميات البرمجية وحل المشكلات.'],
                ['title' => 'أمن المعلومات والشبكات', 'author' => 'وسيم قاسم', 'qty' => 3, 'price' => 22000, 'desc' => 'مبادئ حماية الأنظمة وتشفير البيانات.'],
            ],
            'روايات وأدب' => [
                ['title' => 'الخيميائي', 'author' => 'باولو كويلو', 'qty' => 10, 'price' => 10000, 'desc' => 'رواية عالمية ملهمة تتحدث عن السعي وراء الأحلام.'],
                ['title' => 'ثلاثية غرناطة', 'author' => 'رضوى عاشور', 'qty' => 6, 'price' => 14000, 'desc' => 'ملحمة روائية تاريخية عن الأندلس.'],
                ['title' => 'البؤساء', 'author' => 'فيكتور هوغو', 'qty' => 4, 'price' => 16000, 'desc' => 'رواية إنسانية خالدة عن العدالة والرحمة.'],
                ['title' => 'قواعد العشق الأربعون', 'author' => 'إليف شافاق', 'qty' => 8, 'price' => 13000, 'desc' => 'رواية تمزج بين التصوف والتاريخ في قالب أدبي.'],
            ],
            'تاريخ وفلسفة' => [
                ['title' => 'مقدمة ابن خلدون', 'author' => 'ابن خلدون', 'qty' => 5, 'price' => 20000, 'desc' => 'كتاب مؤسس لعلم الاجتماع وفلسفة التاريخ.'],
                ['title' => 'قصة الحضارة', 'author' => 'ويل ديورانت', 'qty' => 3, 'price' => 25000, 'desc' => 'موسوعة شاملة لتاريخ الحضارات الإنسانية.'],
                ['title' => 'تاريخ دمشق العريق', 'author' => 'عادل الأيوبي', 'qty' => 6, 'price' => 15000, 'desc' => 'سرد تاريخي لأقدم عاصمة مأهولة في التاريخ.'],
            ],
            'تنمية بشرية وإدارة' => [
                ['title' => 'العادات الذرية', 'author' => 'جيمس كلير', 'qty' => 9, 'price' => 14000, 'desc' => 'طريقة عملية لبناء عادات إيجابية وكسر العادات السيئة.'],
                ['title' => 'العادات السبع للناس الأكثر فعالية', 'author' => 'ستيفن كوفي', 'qty' => 7, 'price' => 16000, 'desc' => 'دليل شامل لتطوير الذات والقيادة الشخصية.'],
                ['title' => 'الأب الغني والأب الفقير', 'author' => 'روبرت كيوساكي', 'qty' => 8, 'price' => 12000, 'desc' => 'مبادئ الثقافة المالية وإدارة الاستثمار.'],
                ['title' => 'فن اللامبالاة', 'author' => 'مارك مانسون', 'qty' => 5, 'price' => 11000, 'desc' => 'نهج واقعي للتركيز على الأولويات الحقيقية في الحياة.'],
            ],
            'علوم وفضاء' => [
                ['title' => 'تاريخ موجز للزمن', 'author' => 'ستيفن هوكينغ', 'qty' => 4, 'price' => 17000, 'desc' => 'استكشاف مبسط لأسرار الكون والثقوب السوداء.'],
                ['title' => 'الكون', 'author' => 'كارل ساغان', 'qty' => 5, 'price' => 19000, 'desc' => 'رحلة علمية ممتعة عبر المجرات والنجوم.'],
            ],
        ];

        $books = [];
        foreach ($catalog as $categoryName => $categoryBooks) {
            $category = Category::firstOrCreate(['name' => $categoryName]);

            foreach ($categoryBooks as $b) {
                $books[] = Book::firstOrCreate(
                    ['title' => $b['title']],
                    [
                        'category_id' => $category->id,
                        'author' => $b['author'],
                        'total_quantity' => $b['qty'],
                        'reserved_quantity' => 0,
                        'borrowed_quantity' => 0,
                        'rental_price' => $b['price'],
                        'description' => $b['desc'],
                    ]
                );
            }
        }

        // 3. إنشاء 20 طلب استعارة موزعة على كل الحالات
        $statuses = [
            BorrowingRequestStatus::Pending,
            BorrowingRequestStatus::Preparing,
            BorrowingRequestStatus::Sent,
            BorrowingRequestStatus::Received,
        ];

        $addresses = [
            'دمشق - المزة - شارع الفيلات',
            'دمشق - المالكي - قرب الحديقة',
            'دمشق - أبو رمانة - الشارع الرئيسي',
            'دمشق - المهاجرين - جادة الصالحية',
            'ريف دمشق - جرمانا - الساحة العامة',
        ];

        $owner = User::where('role', UserRole::Owner)->first();
        $totalOwnerEarnings = 0;

        for ($i = 0; $i < 20; $i++) {
            $borrower = $borrowers[$i % count($borrowers)];
            $status = $statuses[$i % count($statuses)];
            $book = $books[$i % count($books)];
            $daysAgo = 20 - $i;

            $createdAt = now()->subDays($daysAgo);
            $approvedAt = in_array($status, [BorrowingRequestStatus::Preparing, BorrowingRequestStatus::Sent, BorrowingRequestStatus::Received])
                ? $createdAt->copy()->addHours(2) : null;
            $sentAt = in_array($status, [BorrowingRequestStatus::Sent, BorrowingRequestStatus::Received])
                ? $createdAt->copy()->addHours(6) : null;
            $receivedAt = ($status === BorrowingRequestStatus::Received)
                ? $createdAt->copy()->addDays(1) : null;

            $request = BorrowingRequest::create([
                'user_id' => $borrower->id,
                'status' => $status,
                'delivery_address' => $addresses[$i % count($addresses)],
                'approved_at' => $approvedAt,
                'sent_at' => $sentAt,
                'received_at' => $receivedAt,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            $expectedReturn = $createdAt->copy()->addDays(14)->toDateString();

            $totalAmount = $book->rental_price;
            BorrowingRequestItem::create([
                'borrowing_request_id' => $request->id,
                'book_id' => $book->id,
                'price_at_request' => $book->rental_price,
                'expected_return_date' => $expectedReturn,
            ]);

            if ($i % 3 === 0) {
                $secondBook = $books[($i + 5) % count($books)];
                $totalAmount += $secondBook->rental_price;
                BorrowingRequestItem::create([
                    'borrowing_request_id' => $request->id,
                    'book_id' => $secondBook->id,
                    'price_at_request' => $secondBook->rental_price,
                    'expected_return_date' => $expectedReturn,
                ]);
            }

            if ($status === BorrowingRequestStatus::Pending) {
                $method = ($i % 2 === 0) ? PaymentMethod::Cash : PaymentMethod::BankTransfer;
                $payStatus = PaymentStatus::Unpaid;
                $confirmedAt = null;
            } else {
                $method = ($i % 4 === 0) ? PaymentMethod::ShamCash : PaymentMethod::Wallet;
                $payStatus = PaymentStatus::Paid;
                $confirmedAt = $approvedAt;
                $totalOwnerEarnings += $totalAmount;
            }

            Payment::create([
                'borrowing_request_id' => $request->id,
                'amount' => $totalAmount,
                'payment_method' => $method,
                'payment_status' => $payStatus,
                'reported_at' => $createdAt,
                'confirmed_at' => $confirmedAt,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }

        if ($owner) {
            $owner->balance += $totalOwnerEarnings;
            $owner->save();
        }
    }
}
