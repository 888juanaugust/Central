{{--
    The drawing of a group of parts, by the name its record gives (config site.groups,
    "drawing"); a name with no drawing gets the carton. $uid keeps the hatching of two
    drawings on one page apart: an id repeated would take the first drawing's colour.
--}}
@php
    $known = ['hydraulic', 'suspension', 'bearing', 'electric', 'radiator', 'gear', 'cable', 'wiper'];
@endphp
@include('client.site.partials.drawings.'.(in_array($drawing ?? '', $known, true) ? $drawing : 'carton'), ['class' => $class, 'uid' => $uid ?? null])
