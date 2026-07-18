<?php

use App\Enums\AiFeature;
use App\Exceptions\AiCreditsExhaustedException;
use App\Jobs\GenerateReplyDraft;
use App\Models\Review;
use App\Services\ChargeAiCredit;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public ?int $replyingId = null;

    public string $replyText = '';

    #[Computed]
    public function reviews()
    {
        return Review::with('item')->latest()->limit(50)->get();
    }

    /**
     * @return array{total: int, average: string, negative: int, spiking: bool}
     */
    #[Computed]
    public function stats(): array
    {
        $reviews = $this->reviews;
        $total = $reviews->count();

        $negative = $reviews->filter(
            fn (Review $r) => $r->rating <= 2 || ($r->sentiment['sentiment'] ?? null) === 'negative',
        )->count();

        return [
            'total' => $total,
            'average' => $total > 0 ? number_format($reviews->avg('rating'), 1) : '0.0',
            'negative' => $negative,
            'spiking' => $total >= 5 && $negative / $total > 0.3,
        ];
    }

    public function generateReply(int $reviewId): void
    {
        $review = Review::findOrFail($reviewId);

        try {
            app(ChargeAiCredit::class)->ensureAvailable($review->restaurant);
        } catch (AiCreditsExhaustedException $e) {
            $this->addError('ai', $e->getMessage());

            return;
        }

        GenerateReplyDraft::dispatch($review);
        session()->flash('ai_status', '✨ Drafting a reply — it will appear shortly. Refresh in a moment.');
    }

    public function openReply(int $reviewId): void
    {
        $review = Review::findOrFail($reviewId);
        $this->replyingId = $review->id;
        $this->replyText = (string) $review->reply;
    }

    public function publishReply(): void
    {
        $review = Review::findOrFail($this->replyingId);
        $review->update(['reply' => $this->replyText, 'replied_at' => now()]);

        $this->reset('replyingId', 'replyText');
        unset($this->reviews);
    }

    public function badgeClass(?string $sentiment): string
    {
        return match ($sentiment) {
            'positive' => 'badge-success',
            'negative' => 'badge-error',
            'neutral' => 'badge-warning',
            default => 'badge-ghost',
        };
    }
}; ?>

<div class="flex flex-col gap-4">
    @if (session('ai_status'))
        <div class="alert alert-info py-2 text-sm">{{ session('ai_status') }}</div>
    @endif
    @error('ai')
        <div class="alert alert-warning py-2 text-sm"><span>{{ $message }}</span><a href="{{ route('billing') }}" class="btn btn-xs">Upgrade</a></div>
    @enderror

    {{-- Stats --}}
    <div class="stats stats-vertical w-full shadow sm:stats-horizontal">
        <div class="stat">
            <div class="stat-title">Reviews</div>
            <div class="stat-value text-primary">{{ $this->stats['total'] }}</div>
        </div>
        <div class="stat">
            <div class="stat-title">Average</div>
            <div class="stat-value text-primary">★ {{ $this->stats['average'] }}</div>
        </div>
        <div class="stat">
            <div class="stat-title">Negative</div>
            <div class="stat-value {{ $this->stats['spiking'] ? 'text-error' : '' }}">{{ $this->stats['negative'] }}</div>
        </div>
    </div>

    @if ($this->stats['spiking'])
        <div class="alert alert-error">Complaints are spiking — more than a third of recent reviews are negative.</div>
    @endif

    {{-- Review list --}}
    <div class="flex flex-col gap-3">
        @forelse ($this->reviews as $review)
            <div class="card bg-base-200" wire:key="rev-{{ $review->id }}">
                <div class="card-body gap-2 p-4">
                    <div class="flex items-center justify-between">
                        <div class="text-primary">
                            {!! str_repeat('★', $review->rating).str_repeat('☆', 5 - $review->rating) !!}
                            @unless ($review->is_public)<span class="badge badge-ghost badge-xs ml-1">private</span>@endunless
                            @if ($review->item)<span class="badge badge-ghost badge-xs ml-1">{{ $review->item->translate('name') }}</span>@endif
                        </div>
                        @if ($review->sentiment)
                            <span class="badge badge-sm {{ $this->badgeClass($review->sentiment['sentiment'] ?? null) }}">
                                {{ $review->sentiment['sentiment'] ?? '—' }}
                            </span>
                        @endif
                    </div>

                    @if ($review->comment)<p class="text-sm opacity-80">{{ $review->comment }}</p>@endif

                    @if ($review->sentiment['topics'] ?? false)
                        <div class="flex flex-wrap gap-1">
                            @foreach ($review->sentiment['topics'] as $topic)
                                <span class="badge badge-outline badge-xs">{{ $topic }}</span>
                            @endforeach
                        </div>
                    @endif

                    @if ($review->reply)
                        <div class="rounded-box mt-1 bg-base-300/50 p-2 text-sm">
                            <span class="text-xs uppercase tracking-wider opacity-50">{{ $review->replied_at ? 'Reply' : 'Draft reply' }}</span>
                            <p class="opacity-80">{{ $review->reply }}</p>
                        </div>
                    @endif

                    <div class="mt-1 flex gap-2">
                        <button wire:click="generateReply({{ $review->id }})" class="btn btn-ghost btn-xs">✨ Draft reply</button>
                        <button wire:click="openReply({{ $review->id }})" class="btn btn-ghost btn-xs">
                            {{ $review->replied_at ? 'Edit reply' : 'Write / publish' }}
                        </button>
                    </div>
                </div>
            </div>
        @empty
            <div class="rounded-box bg-base-200 p-10 text-center opacity-60">No reviews yet.</div>
        @endforelse
    </div>

    {{-- Reply editor --}}
    @if ($replyingId)
        <div class="modal modal-open">
            <div class="modal-box">
                <h3 class="font-display text-lg">Reply to review</h3>
                <textarea wire:model="replyText" rows="4" class="textarea textarea-bordered mt-3 w-full"></textarea>
                <div class="modal-action">
                    <button wire:click="publishReply" class="btn btn-primary btn-sm">Publish</button>
                    <button wire:click="$set('replyingId', null)" class="btn btn-ghost btn-sm">Cancel</button>
                </div>
            </div>
        </div>
    @endif
</div>
