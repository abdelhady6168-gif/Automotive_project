{{--
    The result of "Check size" (App\Services\Models\ModelSizeCheck): the model's
    measured size and framing suggestions. Information only: there is no form
    here. To use a value, type it into the framing form below and save.
    Part of admin/models/show.blade.php; $sizeCheck is never null here.
--}}
@php
    $number = fn (float $value) => rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
@endphp

<section id="size-check" aria-labelledby="size-check-title">
    <h3 id="size-check-title" class="admin-subheading">Size check</h3>

    <div class="admin-panel p-6">
        <p class="break-all text-sm">{{ $sizeCheck['model']->original_filename }}
            <span class="text-muted">· {{ $sizeCheck['model']->isOriginal() ? 'original' : 'optimised' }} · file fingerprint {{ substr($sizeCheck['model']->sha256, 0, 12) }}</span>
        </p>

        @if ($sizeCheck['problem'])
            <p class="admin-error mt-4 text-sm" role="alert">{{ $sizeCheck['problem'] }}</p>
            <p class="mt-2 text-xs text-muted">There are no suggestions. Nothing was changed.</p>
        @else
            @php
                $size = $sizeCheck['report']['bounds']['dimensions'];
                $advice = $sizeCheck['advice'];
            @endphp
            <p class="mt-2 text-xs leading-6 text-muted">
                Measured X {{ $number($size['x']) }} · Y {{ $number($size['y']) }} · Z {{ $number($size['z']) }} in the file's own units · confidence {{ $sizeCheck['report']['confidence'] }}
                @if ($advice['target'])
                    · target length {{ $number($advice['target']) }} studio units for “{{ str($sizeCheck['preset'])->replace('_', ' ') }}” (a visual target, not a real-world size)
                @endif
            </p>

            <div class="mt-5 overflow-x-auto">
                <table class="admin-table">
                    <thead>
                        <tr><th scope="col">Setting</th><th scope="col">Current</th><th scope="col">Suggested</th><th scope="col">Why</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($advice['rows'] as $row)
                            <tr>
                                <th scope="row">{{ $row['setting'] }}</th>
                                <td>{{ $row['current'] }}</td>
                                <td class="text-white">{{ $row['suggested'] ?? 'No suggestion' }}</td>
                                <td class="text-xs leading-5 text-muted">{{ $row['why'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($advice['notes'] !== [])
                <ul class="mt-5 grid gap-2 border-l-2 border-border pl-4 text-xs leading-5 text-muted">
                    @foreach ($advice['notes'] as $note)
                        <li>{{ $note }}</li>
                    @endforeach
                </ul>
            @endif

            <p class="mt-5 text-xs leading-6 text-muted">
                Nothing was changed. To use a value, type it into the framing form below and save.
                @if ($sizeCheck['model']->id !== $publishedId)
                    <span class="text-white/80">This file is not the one on the website; the framing applies to whichever file is published.</span>
                @endif
            </p>
        @endif
    </div>
</section>
