<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Support\TicketStatus;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\placeTestOrder;

/**
 * تیکت پشتیبانی: مشتری در سایت، ادمین در پنل.
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);

    $this->customer = Customer::factory()->create();
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);
});

function openTicket(Customer $customer, array $extra = []): int
{
    Sanctum::actingAs($customer->user);

    return test()->postJson('/api/v1/account/tickets', [
        'subject' => 'کالا خراب رسید',
        'body' => 'بسته آسیب دیده بود.',
        ...$extra,
    ])->assertCreated()->json('data.ticket.id');
}

describe('customer', function (): void {
    it('opens a ticket that waits for staff, with an optional photo', function (): void {
        Storage::fake('private');
        Storage::fake('media');

        $id = openTicket($this->customer, [
            'image' => UploadedFile::fake()->image('damage.jpg', 600, 400),
        ]);

        $ticket = Ticket::query()->findOrFail($id);
        $message = $ticket->messages()->sole();

        expect($ticket->status)->toBe(TicketStatus::AwaitingStaff)
            ->and($ticket->unread_by_staff)->toBeTrue()
            ->and($message->author)->toBe('customer')
            ->and($message->media_id)->not->toBeNull();

        $this->getJson("/api/v1/account/tickets/{$id}")
            ->assertOk()
            ->assertJsonPath('data.ticket.messages.0.attachment_url', "/api/v1/account/tickets/{$id}/messages/{$message->id}/attachment");
    });

    it('lists only his own tickets', function (): void {
        $mine = openTicket($this->customer);
        $other = openTicket(Customer::factory()->create());

        Sanctum::actingAs($this->customer->user);

        $ids = collect($this->getJson('/api/v1/account/tickets')->assertOk()->json('data'))->pluck('id');

        expect($ids->all())->toBe([$mine])->and($ids)->not->toContain($other);
    });

    it('cannot read or reply to somebody elses ticket', function (): void {
        $other = openTicket(Customer::factory()->create());

        Sanctum::actingAs($this->customer->user);

        $this->getJson("/api/v1/account/tickets/{$other}")->assertNotFound();
        $this->postJson("/api/v1/account/tickets/{$other}/messages", ['body' => 'سلام'])->assertNotFound();
    });

    it('cannot attach somebody elses order', function (): void {
        $this->seed(UnitSeeder::class);
        $this->seed(WarehouseSeeder::class);
        $foreignOrder = placeTestOrder()['order'];

        Sanctum::actingAs($this->customer->user);

        $this->postJson('/api/v1/account/tickets', [
            'subject' => 'سفارش من',
            'body' => 'مشکل دارد',
            'order_id' => $foreignOrder->id,
        ])->assertUnprocessable();
    });

    it('rejects a file that is not an image', function (): void {
        Sanctum::actingAs($this->customer->user);

        $this->postJson('/api/v1/account/tickets', [
            'subject' => 'فایل',
            'body' => 'متن',
            'image' => UploadedFile::fake()->create('virus.exe', 10),
        ])->assertUnprocessable();
    });
});

describe('staff', function (): void {
    it('answers, which flips the ticket to answered and unread for the customer', function (): void {
        $id = openTicket($this->customer);

        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/tickets/{$id}/messages", ['body' => 'بررسی می‌کنیم'])->assertCreated();

        $ticket = Ticket::query()->findOrFail($id);

        expect($ticket->status)->toBe(TicketStatus::AwaitingCustomer)
            ->and($ticket->unread_by_customer)->toBeTrue()
            ->and($ticket->unread_by_staff)->toBeFalse();

        // مشتری نام کارمند را نمی‌بیند.
        Sanctum::actingAs($this->customer->user);
        $messages = $this->getJson("/api/v1/account/tickets/{$id}")->assertOk()->json('data.ticket.messages');

        expect($messages[1]['author_name'])->toBe('پشتیبانی');
    });

    it('reopens when the customer writes again, and a closed ticket needs reopening for staff', function (): void {
        $id = openTicket($this->customer);

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/tickets/{$id}/close")->assertOk();
        $this->postJson("/api/v1/admin/tickets/{$id}/messages", ['body' => 'x'])->assertConflict();

        Sanctum::actingAs($this->customer->user);
        $this->postJson("/api/v1/account/tickets/{$id}/messages", ['body' => 'هنوز مشکل دارم'])->assertCreated();

        expect(Ticket::query()->findOrFail($id)->status)->toBe(TicketStatus::AwaitingStaff);
    });

    it('lists awaiting tickets first by default, oldest waiting on top', function (): void {
        $first = openTicket($this->customer);
        $this->travel(5)->minutes();
        $second = openTicket(Customer::factory()->create());

        Sanctum::actingAs($this->admin);

        $ids = collect($this->getJson('/api/v1/admin/tickets')->assertOk()->json('data'))->pluck('id')->all();

        expect($ids)->toBe([$first, $second]);
    });

    it('needs the tickets permission', function (): void {
        $id = openTicket($this->customer);

        $nobody = User::factory()->create();
        $nobody->assignRole(Roles::SHIPPING_CLERK);
        Sanctum::actingAs($nobody);

        $this->getJson('/api/v1/admin/tickets')->assertForbidden();
        $this->postJson("/api/v1/admin/tickets/{$id}/messages", ['body' => 'x'])->assertForbidden();
    });
});
