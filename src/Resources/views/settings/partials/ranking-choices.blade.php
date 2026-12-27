{{-- What a Rankings post ranks by, and which rankings show their figures. --}}
<div class="rm-rank-choices mb-2">
    <label class="rm-mini-label">{{ trans('ratting-manager::notification_settings.rank_by') }}</label>
    <div class="rm-notif-desc mb-2">{{ trans('ratting-manager::notification_settings.rank_by_intro') }}</div>
    @foreach($choices as $by => $choice)
        @php
            $on = old("rankings.{$key}") === null ? $choice['on'] : (bool) old("rankings.{$key}.{$by}.on");
            $figures = old("rankings.{$key}") === null ? $choice['figures'] : (bool) old("rankings.{$key}.{$by}.figures");
        @endphp
        <div class="rm-rank-choice" data-on="{{ $on ? '1' : '0' }}">
            <div class="custom-control custom-checkbox">
                <input type="checkbox" class="custom-control-input rm-rank-on" id="rm-rank-{{ $key }}-{{ $by }}" name="rankings[{{ $key }}][{{ $by }}][on]" value="1" @if($on) checked @endif>
                <label class="custom-control-label" for="rm-rank-{{ $key }}-{{ $by }}">{{ trans('ratting-manager::notification_settings.rank_by_' . $by) }}</label>
            </div>
            <div class="custom-control custom-checkbox rm-rank-figures">
                <input type="checkbox" class="custom-control-input" id="rm-rank-{{ $key }}-{{ $by }}-figures" name="rankings[{{ $key }}][{{ $by }}][figures]" value="1" @if($figures) checked @endif>
                <label class="custom-control-label" for="rm-rank-{{ $key }}-{{ $by }}-figures">{{ trans('ratting-manager::notification_settings.rank_figures_' . $by) }}</label>
            </div>
        </div>
    @endforeach
</div>
