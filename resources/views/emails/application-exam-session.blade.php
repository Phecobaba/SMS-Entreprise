<p>Hello,</p>
<p>{{ $childFirstName }} has been assigned to the following entrance exam session:</p>
@if($classLabel)<p>Class applied for: {{ $classLabel }}</p>@endif
<p><strong>{{ $sessionName }}</strong><br>
Date: {{ $sessionDate }}<br>
Time: {{ $sessionTime }}<br>
Venue: {{ $venue }}</p>
<p><a href="{{ $statusUrl }}">Check application status</a></p>
