{{-- "Needs attention" as a panel: every item on its own line, the first eight (most urgent first); the bell lists
     every one. Needs: $attention. Used by every staff dashboard. --}}
<section class="card-sies h-100" aria-labelledby="attention-heading">
    <div class="card-header-sies">
        <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2" id="attention-heading"><x-icon name="alert" :size="16" /> Needs attention</h2>
    </div>
    @if (count($attention) === 0)
        <div class="attention-clear"><x-icon name="check" :size="16" /> All caught up. Nothing needs attention right now.</div>
    @else
        <ul class="attention-list">
            @foreach (array_slice($attention, 0, 8) as $item)
                <li>
                    <a href="{{ $item['url'] }}" title="{{ $item['label'] }}">
                        <span class="attention-count is-{{ $item['tone'] }}">{{ $item['count'] }}</span>
                        <span class="attention-label">{{ $item['label'] }}</span>
                        <span class="attention-go" aria-hidden="true"><x-icon name="arrow" :size="14" /></span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
