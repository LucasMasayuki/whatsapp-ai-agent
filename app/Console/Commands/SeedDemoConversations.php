<?php

namespace App\Console\Commands;

use App\Conversations\InboundCommands;
use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Contact;
use App\Models\Conversation;
use App\Outbound\TemplateCatalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('demo:conversations {--fresh : Delete existing demo conversations first}')]
#[Description('Create fictional conversations so the admin panel has something to show')]
class SeedDemoConversations extends Command
{
    /** Fake numbers in a reserved-looking range; never real customers. */
    private const PREFIX = '55119000000';

    public function handle(): int
    {
        if ($this->option('fresh')) {
            Contact::where('wa_id', 'like', self::PREFIX.'%')->delete();
        }

        $this->conversation('01', 'Maria Souza', ConversationStatus::Bot, null, [
            [-42, 'in', 'oi! vocês entregam em pinheiros?'],
            [-41, 'bot', "Oi, Maria! Entregamos sim em Pinheiros 🍕\nTaxa de *R$ 8,00* e tempo estimado de 40 minutos.", MessageStatus::Read],
            [-40, 'in', 'e quais pizzas vegetarianas tem?'],
            [-39, 'bot', "Temos a *Margherita* (R$ 69,00), a *Quatro Queijos* (R$ 74,00) e a *Vegana de Abobrinha* (R$ 76,00).\nPara pedir é só acessar example.com/pedir.", MessageStatus::Read],
            [-38, 'in', 'perfeito, obrigada!'],
            [-38, 'bot', 'Imagina! Bom apetite 😊', MessageStatus::Delivered],
        ]);

        // Feedback template -> "Ruim" button -> handed to a person, no AI involved.
        $this->conversation('02', 'João Pereira', ConversationStatus::Human, 'avaliação ruim do pedido FD-1042', [
            [-14, 'sys', 'order_feedback', MessageStatus::Read, null, ['customer_name' => 'João', 'order_code' => 'FD-1042']],
            [-12, 'button', '😞 Ruim'],
            [-12, 'bot', InboundCommands::THANKS['bad'], MessageStatus::Read],
            [-9, 'in', 'a pizza chegou fria e a borda queimada'],
        ]);

        $this->conversation('03', 'Ana Lima', ConversationStatus::Human, 'assumida no painel', [
            [-30, 'in', 'vocês fazem pizza sem glúten?'],
            [-29, 'bot', 'Fazemos sim! A massa sem glúten está disponível na pizza média. Ela é preparada na mesma cozinha, então pode haver contaminação cruzada.', MessageStatus::Read],
            [-28, 'in', 'tenho doença celíaca, é seguro?'],
            [-27, 'agent', 'Oi Ana, aqui é a Carla, da pizzaria. Para doença celíaca não recomendamos, justamente pelo risco de contaminação cruzada. Sinto muito!', MessageStatus::Read],
            [-25, 'in', 'entendi, obrigada pela sinceridade'],
            [-24, 'agent', 'Nós que agradecemos! Qualquer dúvida, é só chamar.', MessageStatus::Delivered],
        ]);

        // Conversation opened by the business with an approved template.
        $this->conversation('04', 'Carlos Mendes', ConversationStatus::Bot, null, [
            [-6, 'sys', 'order_out_for_delivery', MessageStatus::Read, null, ['customer_name' => 'Carlos', 'order_code' => 'FD-2210', 'eta' => '20:20']],
            [-3, 'in', 'oba! consigo pagar com pix na entrega?'],
            [-3, 'bot', 'Consegue sim, Carlos! O entregador leva o QR Code do PIX, e também aceita cartão de crédito e débito. 🍕', MessageStatus::Read],
            [-1, 'in', 'valeu!'],
        ]);

        $this->conversation('05', null, ConversationStatus::Bot, null, [
            [-60 * 26, 'in', 'que horas vocês abrem domingo?'],
            [-60 * 26, 'bot', 'Aos domingos abrimos das 18h às 23h!', MessageStatus::Failed, 'Message undeliverable'],
        ]);

        $this->conversation('06', 'Beatriz Rocha', ConversationStatus::Closed, null, [
            [-60 * 30, 'in', 'aceitam vale-refeição?'],
            [-60 * 30, 'bot', 'Aceitamos PIX, cartão de crédito e débito na entrega, ou pagamento pelo site. Vale-refeição ainda não.', MessageStatus::Read],
        ]);

        $this->conversation('07', 'Rafael Costa', ConversationStatus::Bot, null, [
            [-50, 'sys', 'order_confirmed', MessageStatus::Read, null, ['customer_name' => 'Rafael', 'order_code' => 'FD-3301', 'eta' => '21:30']],
            [-49, 'button', 'Parar notificações'],
            [-49, 'bot', InboundCommands::OPTED_OUT, MessageStatus::Read],
        ], optedOut: true);

        $this->info('7 demo conversations created. Open the panel to see them.');

        return self::SUCCESS;
    }

    /**
     * Script lines: [minutes from now, who, text, status, error, template values].
     * who: in (customer text), button (customer tapped a template button),
     * bot, agent, sys (template; "text" is the template event).
     *
     * @param  list<array>  $script
     */
    private function conversation(string $suffix, ?string $name, ConversationStatus $status, ?string $reason, array $script, bool $optedOut = false): void
    {
        $contact = Contact::updateOrCreate(
            ['wa_id' => self::PREFIX.$suffix],
            ['name' => $name, 'opted_out_at' => $optedOut ? now() : null],
        );
        $conversation = Conversation::create(['contact_id' => $contact->id, 'status' => $status, 'handoff_reason' => $reason]);

        $lastInbound = null;
        $lastInboundAt = null;
        $at = null;

        foreach ($script as $i => $line) {
            [$minutes, $who, $text] = $line;
            $at = Carbon::now()->addMinutes($minutes)->addSeconds($i);
            $inbound = in_array($who, ['in', 'button'], true);
            $template = null;

            if ($who === 'sys') {
                $template = app(TemplateCatalog::class)->build($text, $line[5], $line[5]['order_code'] ?? '');
                $text = $template['preview'];
            }

            $message = $conversation->messages()->create([
                'wa_message_id' => 'wamid.demo.'.$contact->wa_id.'.'.$i.'.'.uniqid(),
                'direction' => $inbound ? MessageDirection::Inbound : MessageDirection::Outbound,
                'in_reply_to_id' => $who === 'bot' ? $lastInbound?->id : null,
                'notification_key' => $template ? 'demo:'.$contact->wa_id.':'.$i : null,
                'type' => match ($who) {
                    'sys' => 'template',
                    'button' => 'button',
                    default => 'text',
                },
                'body' => $text,
                'status' => $inbound ? MessageStatus::Received : ($line[3] ?? MessageStatus::Delivered),
                'error' => isset($line[4]) ? ['message' => $line[4]] : null,
                'payload' => $template ? [
                    'template' => $template['template'],
                    'language' => $template['language'],
                    'category' => $template['category'],
                    'components' => $template['components'],
                    'buttons' => $template['buttons'],
                ] : null,
            ]);
            $message->forceFill(['created_at' => $at, 'updated_at' => $at])->save();

            if ($inbound) {
                $lastInbound = $message;
                $lastInboundAt = $at;
            }
        }

        $conversation->update(['last_inbound_at' => $lastInboundAt, 'last_message_at' => $at]);
    }
}
