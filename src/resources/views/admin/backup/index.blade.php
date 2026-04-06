@extends('layouts.app')
@section('title', __('app.admin.backupTitle'))

@section('content')
<div class="max-w-7xl mx-auto px-4 py-8" x-data="backupManager()">
    <div class="mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Backup/Restore</h1>
        </div>
    </div>

    {{-- Create backup button --}}
    <div class="bg-white border border-gray-200 rounded-lg p-6 mb-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-4">{{ __('app.admin.createBackup') }}</h2>
        <div class="flex items-center gap-3">
            <button @click="createBackup()" :disabled="creating" 
                    class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700 disabled:opacity-50">
                <span x-text="creating ? '{{ __('app.admin.creating') }}...' : '{{ __('app.admin.createBackupBtn') }}'"></span>
            </button>
            <span x-show="lastBackup" x-text="lastBackup" class="text-sm text-gray-500"></span>
        </div>
        <p class="mt-2 text-sm text-gray-500">{{ __('app.admin.backupInfo') }}</p>
    </div>

    {{-- Backup list --}}
    <div class="bg-white border border-gray-200 rounded-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-lg font-semibold text-gray-800">{{ __('app.admin.backupList') }}</h2>
        </div>
        
        @if($backups->isEmpty())
        <div class="px-6 py-8 text-center text-gray-400">
            {{ __('app.admin.noBackups') }}
        </div>
        @else
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left font-medium text-gray-600">{{ __('app.admin.backupName') }}</th>
                    <th class="px-6 py-3 text-left font-medium text-gray-600">{{ __('app.admin.backupSize') }}</th>
                    <th class="px-6 py-3 text-left font-medium text-gray-600">{{ __('app.admin.backupDate') }}</th>
                    <th class="px-6 py-3 text-right font-medium text-gray-600">{{ __('app.admin.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($backups as $backup)
                <tr>
                    <td class="px-6 py-4 font-mono text-sm">{{ $backup['filename'] }}</td>
                    <td class="px-6 py-4 text-sm">{{ number_format($backup['size'] / 1024, 2) }} KB</td>
                    <td class="px-6 py-4 text-sm">{{ $backup['created_at_formatted'] }}</td>
                    <td class="px-6 py-4 text-right">
                        <div class="flex items-center justify-end gap-2">
<a href="{{ route('admin.backup.download', $backup['filename']) }}" 
   class="text-indigo-600 hover:underline text-sm font-medium"
   title="Download">
   Download
</a>
                            <button @click="restoreBackup('{{ $backup['filename'] }}')" 
                                    :disabled="restoring === '{{ $backup['filename'] }}'"
                                    class="text-green-600 hover:underline text-sm font-medium"
                                    title="{{ __('app.admin.restore') }}">
                                {{ __('app.admin.restore') }}
                            </button>
                            <button @click="deleteBackup('{{ $backup['filename'] }}')" 
                                    :disabled="deleting === '{{ $backup['filename'] }}'"
                                    class="text-red-600 hover:underline text-sm font-medium"
                                    title="{{ __('app.admin.delete') }}">
                                {{ __('app.admin.delete') }}
                            </button>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>

<script>
function backupManager() {
    return {
        creating: false,
        restoring: null,
        deleting: null,
        lastBackup: null,
        
        createBackup() {
            this.creating = true;
            
            fetch('{{ route("admin.backup.create") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            })
            .then(response => response.json())
            .then(data => {
                this.creating = false;
                if (data.success) {
                    this.lastBackup = data.message;
                    // Refresh the page to show the new backup
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                this.creating = false;
                alert('Error creating backup: ' + error.message);
            });
        },
        
        restoreBackup(filename) {
            if (!confirm('{{ __('app.admin.confirmRestore') }}')) {
                return;
            }
            
            this.restoring = filename;
            
            fetch('{{ route("admin.backup.restore", "FILENAME") }}'.replace('FILENAME', filename), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            })
            .then(response => response.json())
            .then(data => {
                this.restoring = null;
                if (data.success) {
                    alert('{{ __('app.admin.restoreSuccess') }}');
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                this.restoring = null;
                alert('Error restoring backup: ' + error.message);
            });
        },
        
        deleteBackup(filename) {
            if (!confirm('{{ __('app.admin.confirmDelete') }}')) {
                return;
            }
            
            this.deleting = filename;
            
            fetch('{{ route("admin.backup.delete", "FILENAME") }}'.replace('FILENAME', filename), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            })
            .then(response => response.json())
            .then(data => {
                this.deleting = null;
                if (data.success) {
                    // Refresh the page to remove the deleted backup
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                this.deleting = null;
                alert('Error deleting backup: ' + error.message);
            });
        }
    }
}
</script>
@endsection