@extends('layouts.admin')

@section('content')
<div class="container mx-auto px-4 py-8">
    <h1 class="text-2xl font-bold mb-6">QRZ Status Dashboard</h1>
    
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @foreach($events as $event)
        <div class="bg-white rounded-lg shadow p-6">
            <h2 class="text-xl font-semibold">{{ $event->name ?: $event->callsign }}</h2>
            <p class="text-gray-600">{{ $event->slug }}</p>
            
            <div class="mt-4">
                <p class="text-sm">
                    <span class="font-medium">Last Sync:</span> 
                    {{ $event->qrz_last_sync_at ? $event->qrz_last_sync_at->format('Y-m-d H:i') : 'Never' }}
                </p>
                
                <p class="text-sm mt-2">
                    <span class="font-medium">Status:</span> 
                    @if($event->qrz_api_key)
                        <span class="text-green-600">Configured</span>
                    @else
                        <span class="text-red-600">Not Configured</span>
                    @endif
                </p>
                
                <div class="mt-4">
                    <img src="{{ route('event.status-image', $event->slug) }}" alt="Status Preview" class="h-20">
                </div>
                
                <button 
                    class="mt-4 px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600"
                    onclick="syncEvent({{ $event->id }})"
                >
                    Sync Now
                </button>
            </div>
        </div>
        @endforeach
    </div>
</div>

<script>
    function syncEvent(eventId) {
        fetch(`/admin/qrz-status/${eventId}`)
            .then(response => response.json())
            .then(data => {
                alert(`Sync result: ${data.message}`);
                location.reload();
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Sync failed');
            });
    }
</script>
@endsection