@php
    use App\Client\Http\CheckInPhotoController;
    use App\Domain\Shared\Format;
@endphp
{{-- The photos of a visit, on the check-in's form and in the list's window. The time is when Central received each one. --}}
<ul class="ae-visit-photos">
    @foreach ($checkIn->photos()->orderBy('id')->get() as $photo)
        @php $photoUrl = CheckInPhotoController::url($photo); @endphp
        <li>
            <a href="{{ $photoUrl }}" target="_blank" rel="noopener">
                <img src="{{ $photoUrl }}" alt="{{ __('Photo :n of the visit', ['n' => $loop->iteration]) }}">
            </a>
            <span>{{ __('Received :time', ['time' => Format::dateTime($photo->created_at)]) }}</span>
        </li>
    @endforeach
</ul>
