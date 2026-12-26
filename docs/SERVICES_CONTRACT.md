# عقد الخدمات المشتركة (للمطور الثاني)

الخدمتان جاهزتان ومُختبَرتان. **لا تعدّل داخلهما** (إلا بـ Pull Request يوافق عليه الطرفان): استدعِ الدوال فقط.

> القاعدة الذهبية: لا تكتب مباشرة في أعمدة `reserved_quantity` / `borrowed_quantity` ولا في جدولي
> `inventory_movements` و `notifications`. كل ذلك يتم عبر الخدمتين.

```php
use App\Services\InventoryService;
use App\Services\NotificationService;

public function __construct(
    private readonly InventoryService $inventory,
    private readonly NotificationService $notifications,
) {}
```

## InventoryService  (`app/Services/InventoryService.php`)

كل دالة: داخل Transaction خاصة بها، تقفل الصفوف، ذرّية (كلها أو لا شيء)، وترمي `BusinessException` (409) إذا
كانت الحالة لا تسمح (مثلاً الشحن مرتين). **هي تغيّر المخزون وحالة عناصر الطلب فقط، ولا تغيّر حالة الطلب نفسه.**

| الدالة | متى | الأثر |
|---|---|---|
| `reserve($request, $actor)` | إنشاء الطلب (المطور الأول) | محجوز +1 لكل عنصر |
| `release($request, $actor)` | **رفض** الطلب أو إلغاؤه قبل الإرسال | محجوز -1، العناصر cancelled |
| `ship($request, $actor)` | تحويل الطلب إلى "تم الإرسال" | محجوز -1، مستعار +1، العناصر borrowed |
| `confirmReturn($item, $actor): bool` | المالك استلم كتاباً | مستعار -1، العنصر returned + `actual_return_date`؛ يرجع `true` إذا كان آخر كتاب في الطلب |
| `adjustTotal($book, $newTotal, $actor, $notes)` | المالك يعدّل الكمية الإجمالية | يرفض (422) إذا أقل من محجوز+مستعار |

`$actor` = المستخدم المنفّذ (يُسجَّل في `inventory_movements.actor_user_id`).

### مثال: إرسال طلب (قسمك)
```php
DB::transaction(function () use ($request, $actor) {
    // قاعدة الدفع (4.2 في الوثيقة) تتحقق منها أنت قبل الاستدعاء:
    // غير النقدي => يجب أن يكون payment_status = paid
    $this->inventory->ship($request, $actor);          // المخزون + العناصر

    $request->status = BorrowingRequestStatus::Sent;   // حالة الطلب (عندك)
    $request->sent_at = now();
    $request->save();

    $this->notifications->requestStatusChanged($request);
});
```

### مثال: رفض طلب
```php
DB::transaction(function () use ($request, $actor) {
    $this->inventory->release($request, $actor);
    $request->status = BorrowingRequestStatus::Rejected;
    $request->save();
    $this->notifications->requestStatusChanged($request);
});
```

### مثال: تأكيد إرجاع كتاب
```php
DB::transaction(function () use ($item, $actor) {
    $complete = $this->inventory->confirmReturn($item, $actor);
    $this->notifications->returnConfirmed($item);

    if ($complete) {
        $request = $item->borrowingRequest;
        $request->status = BorrowingRequestStatus::Returned;
        $request->save();
        $this->notifications->requestStatusChanged($request);
    }
});
```

### مثال: تعديل كتاب
```php
$book->fill($data)->save();                         // title, author, price ... (ليس total_quantity)
if (isset($data['total_quantity'])) {
    $this->inventory->adjustTotal($book, (int) $data['total_quantity'], $request->user());
}
```
أيضاً قبل حذف كتاب (Soft Delete): امنع الحذف إذا كان `reserved_quantity + borrowed_quantity > 0`.

## NotificationService  (`app/Services/NotificationService.php`)

كل إشعار يُكتب **بلغة المستلم** (`preferred_language`) وليس بلغة من نفّذ العملية. النصوص في
`lang/ar/notifications.php` و `lang/en/notifications.php`.

| الدالة | المستلم | متى |
|---|---|---|
| `newRequest($request)` | كل المالكين | (يستدعيها المطور الأول عند إنشاء الطلب) |
| `requestStatusChanged($request)` | المستعير | **بعد** حفظ الحالة الجديدة (النص يُختار من `$request->status`) |
| `paymentUpdated($request)` | المستعير | بعد تغيير `payment_status` إلى paid أو unpaid |
| `returnConfirmed($item)` | المستعير | بعد تأكيد إرجاع كتاب |
| `returnReminder($request, $items): bool` | المستعير | من الأمر المجدول (انظر أدناه) |

لإشعار جديد: أضف case في `App\Enums\NotificationType`، والنصوص في ملفَّي اللغة، ودالة في الخدمة.

### الأمر المجدول `notifications:send-return-reminders` (يومياً 08:00)
```php
$today = today();
$requests = BorrowingRequest::query()
    ->whereHas('items', fn ($q) => $q->where('item_status', 'borrowed')->whereDate('expected_return_date', '<=', $today->copy()->addDays(3)))
    ->with('user')
    ->get();

foreach ($requests as $request) {
    // التذكير: قبل 3 أيام، قبل يوم، يوم الاستحقاق، ثم يومياً بعد التأخر
    $items = $request->items()->with('book')
        ->where('item_status', 'borrowed')
        ->where(function ($q) use ($today) {
            $q->whereDate('expected_return_date', '<', $today)                       // متأخر
              ->orWhereIn('expected_return_date', [
                  $today->toDateString(),                                            // اليوم
                  $today->copy()->addDay()->toDateString(),                          // غداً
                  $today->copy()->addDays(3)->toDateString(),                        // بعد 3 أيام
              ]);
        })->get();

    $this->notifications->returnReminder($request, $items);   // يمنع التكرار في اليوم نفسه تلقائياً
}
```
وفي `routes/console.php`: `Schedule::command('notifications:send-return-reminders')->dailyAt('08:00');`

## ملفات المسارات
لا تعدّل `routes/api.php`. مساراتك في `routes/api/owner.php` (للمالك فقط) و `routes/api/notifications.php`
(للدورين). المسارات الموجودة فيها مجرد قائمة بما هو مخطط.

## Factories للاختبارات
`BorrowingRequest::factory()`، `BorrowingRequestItem::factory()->status(ItemStatus::Borrowed)->dueOn('2026-12-30')`،
`Payment::factory()->paid()`، `Book::factory()->unavailable()`، `User::factory()->owner()->english()`.
