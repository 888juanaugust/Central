{{-- Before the avatar: who is signed in, and for which customer. --}}
@php($buyer = auth('customer')->user())
<div class="ae-user-id">
    <span class="ae-user-name">{{ $buyer->name }}</span>
    @if ($buyer->customer)
        <span class="ae-user-role">{{ $buyer->customer->name }}</span>
    @endif
</div>
