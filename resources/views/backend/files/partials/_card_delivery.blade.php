{{-- Delivery card, only on "Upload New File". Expects $receivers. --}}
@use('App\Services\Backend\FileVersionService')
@php
  $deliveryToday = FileVersionService::today()->format('Y-m-d');
  $deliveryUserId = auth()->id();
  $receiverDefault = ($receivers ?? collect())->contains('id', $deliveryUserId) ? $deliveryUserId : null;
  $duplicateIds = collect(session('duplicate_file_ids', []))
      ->filter(fn ($id) => is_numeric($id))
      ->map(fn ($id) => (int) $id)
      ->values();
@endphp
<x-files.card title="Delivery">
  <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="min-w-0 sm:col-span-2 lg:col-span-4">
      <x-files.field type="file" name="file" label="DCT file" :required="true" accept=".xlsx,.xls,.xlsb,.xlsm,.csv,.txt,.zip,.pdf" hint="Up to 100 MB. Allowed: xlsx, xls, xlsb, xlsm, csv, txt, zip, pdf." />
      @if($duplicateIds->isNotEmpty())
        <div class="mt-3">
          <x-files.duplicate-warning :ids="$duplicateIds" :message="$errors->first('confirm_duplicate')" />
        </div>
      @endif
    </div>

    <x-files.field name="version_name" label="Version name" :value="old('version_name')" :maxlength="255" />
    <x-files.field name="sender_first_name" label="Sender first name" :value="old('sender_first_name')" :maxlength="255" />
    <x-files.field name="sender_last_name" label="Sender last name" :required="true" :value="old('sender_last_name')" :maxlength="255" />
    <x-files.field name="sender_email" type="email" label="Sender email" :value="old('sender_email')" :maxlength="255" />
    <x-files.field name="sender_organisation" label="Sender organisation" :value="old('sender_organisation')" :maxlength="255" />

    <x-files.field name="received_by" type="select" label="Received by" :required="true">
      <option value="">Select a user</option>
      @foreach(($receivers ?? collect()) as $receiver)
        <option value="{{ $receiver->id }}" @selected((string) old('received_by', $receiverDefault) === (string) $receiver->id)>{{ $receiver->last_name }}, {{ $receiver->first_name }}</option>
      @endforeach
    </x-files.field>
    <x-files.field name="received_at" type="date" label="Received on" :required="true" :max="$deliveryToday" :value="old('received_at', $deliveryToday)" />

    <x-files.field class="sm:col-span-2 lg:col-span-4" name="email_text" type="textarea" label="Email text or notes" :rows="5" :maxlength="10000" :value="old('email_text')" />
  </div>
</x-files.card>
