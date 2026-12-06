<?php

namespace Tests\Feature\Outbound;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Jobs\NotifyOrderStatus;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use App\Outbound\OrderNotifier;
use App\Outbound\TemplateCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Tests\TestCase;

class OrderNotificationsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array> */
    private array $sent = [];

    /** Response the fake Graph API returns instead of success, if set. */
    private ?array $graphError = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['whatsapp_templates.feedback_delay_minutes' => 0]);

        Http::fake(['graph.facebook.com/*' => function (Request $request) {
            if ($this->graphError) {
                return Http::response(['error' => $this->graphError], 404);
            }

            $this->sent[] = $request->data();

            return Http::response(['messages' => [['id' => 'wamid.TPL'.count($this->sent)]]]);
        }]);
    }

    public function test_catalog_builds_body_parameters_and_per_order_button_payloads(): void
    {
        $built = (new TemplateCatalog)->build('order_feedback', [
            'customer_name' => 'Maria',
            'order_code' => 'FD-1042',
        ], 'FD-1042');

        $this->assertSame('avaliacao_pedido', $built['template']);
        $this->assertSame('marketing', $built['category']);
        $this->assertSame('Oi, Maria! Seu pedido *FD-1042* chegou bem? Conta pra gente como foi:', $built['preview']);
        $this->assertSame(
            [['type' => 'text', 'text' => 'Maria'], ['type' => 'text', 'text' => 'FD-1042']],
            $built['components'][0]['parameters'],
        );
        $this->assertSame('quick_reply', $built['components'][3]['sub_type']);
        $this->assertSame('2', $built['components'][3]['index']);
        $this->assertSame('FEEDBACK:FD-1042:bad', $built['components'][3]['parameters'][0]['payload']);
    }

    public function test_catalog_rejects_missing_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TemplateCatalog)->build('order_confirmed', ['customer_name' => 'Maria']);
    }

    public function test_new_order_with_opt_in_sends_the_confirmation_template(): void
    {
        $order = $this->order();

        $message = Message::sole();
        $this->assertSame('template', $message->type);
        $this->assertSame("order:{$order->id}:order_confirmed", $message->notification_key);
        $this->assertSame(MessageStatus::Accepted, $message->status);
        $this->assertStringContainsString('Recebemos seu pedido *FD-1042*', $message->body);
        $this->assertSame('Maria Souza', Contact::sole()->name);

        [$request] = $this->sent;
        $this->assertSame('template', $request['type']);
        $this->assertSame('5511999990000', $request['to']);
        $this->assertSame('pedido_confirmado', $request['template']['name']);
        $this->assertSame(['code' => 'pt_BR'], $request['template']['language']);
        $this->assertSame('Maria', $request['template']['components'][0]['parameters'][0]['text']);
        $this->assertSame('OPT_OUT', $request['template']['components'][1]['parameters'][0]['payload']);
    }

    public function test_status_changes_send_the_matching_templates_once(): void
    {
        $order = $this->order();

        $order->update(['status' => 'preparing']);          // no template for this status
        $order->update(['status' => 'out_for_delivery']);
        $order->update(['neighborhood' => 'Pinheiros']);     // not a status change
        $order->update(['status' => 'delivered']);

        $this->assertSame(
            ['pedido_confirmado', 'pedido_saiu_para_entrega', 'avaliacao_pedido'],
            array_column(array_column($this->sent, 'template'), 'name'),
        );
        $this->assertSame(1, Conversation::count());
    }

    public function test_same_event_is_never_sent_twice(): void
    {
        $order = $this->order(status: 'out_for_delivery');

        app(OrderNotifier::class)->notify($order, 'order_out_for_delivery');
        $order->update(['status' => 'preparing']);
        $order->update(['status' => 'out_for_delivery']);

        $this->assertCount(1, $this->sent);
    }

    public function test_no_template_without_opt_in(): void
    {
        $this->order(optIn: false);

        $this->assertSame([], $this->sent);
        $this->assertSame(0, Message::count());
    }

    public function test_no_template_to_a_number_that_opted_out(): void
    {
        Contact::create(['wa_id' => '5511999990000', 'opted_out_at' => now()]);

        $this->order();

        $this->assertSame([], $this->sent);
    }

    public function test_feedback_request_is_delayed_and_dropped_if_the_order_changed(): void
    {
        config(['whatsapp_templates.feedback_delay_minutes' => 30]);
        Queue::fake();
        $order = $this->order(status: 'out_for_delivery');

        $order->update(['status' => 'delivered']);

        Queue::assertPushed(NotifyOrderStatus::class, fn (NotifyOrderStatus $job) => $job->event === 'order_feedback'
            && $job->delay !== null
            && $job->expectedStatus === 'delivered');

        // Canceled before the delayed job ran: no feedback request.
        $order->update(['status' => 'canceled']);
        (new NotifyOrderStatus($order->id, 'order_feedback', 'delivered'))->handle(app(OrderNotifier::class));

        $this->assertSame(0, Message::where('type', 'template')->count());
    }

    public function test_rejected_template_is_marked_failed_with_metas_reason(): void
    {
        $this->graphError = [
            'message' => 'Template name does not exist in the translation',
            'code' => 132001,
        ];

        $this->order();

        $message = Message::sole();
        $this->assertSame(MessageStatus::Failed, $message->status);
        $this->assertSame(132001, $message->error['code']);
    }

    public function test_notification_uses_the_open_conversation(): void
    {
        $contact = Contact::create(['wa_id' => '5511999990000', 'name' => 'Maria']);
        $open = $contact->conversations()->create(['status' => 'human']);

        $this->order();

        $this->assertSame($open->id, Message::where('direction', MessageDirection::Outbound)->sole()->conversation_id);
    }

    private function order(string $status = 'received', bool $optIn = true): Order
    {
        return Order::create([
            'code' => 'FD-1042',
            'customer_wa_id' => '5511999990000',
            'customer_name' => 'Maria Souza',
            'whatsapp_updates' => $optIn,
            'status' => $status,
            'items' => ['1x Margherita'],
            'total_cents' => 6900,
            'placed_at' => now(),
            'eta_at' => now()->addMinutes(40),
        ]);
    }
}
