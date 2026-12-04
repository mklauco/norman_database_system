<!-- Substance Information (Static Section) -->
<tr class="bg-gray-50">
  <td colspan="4" class="border border-gray-300 px-3 py-2 font-semibold text-center text-gray-800 bg-lime-100">
      Substance Information
  </td>
</tr>
<tr>
  <td class="border border-gray-300 px-3 py-2 font-medium text-gray-700">Substance Name</td>
  <td class="border border-gray-300 px-3 py-2" x-text="record?.substance?.name ?? ''"></td>
  <td class="border border-gray-300 px-3 py-2" x-text="record?.substance?.name ?? ''"></td>
  <td class="border border-gray-300 px-3 py-2" x-text="record?.substance?.name ?? ''"></td>
</tr>
<tr class="bg-gray-50">
  <td class="border border-gray-300 px-3 py-2 font-medium text-gray-700">CAS Number</td>
  <td class="border border-gray-300 px-3 py-2" x-text="record?.substance?.cas_number ?? ''"></td>
  <td class="border border-gray-300 px-3 py-2" x-text="record?.substance?.cas_number ?? ''"></td>
  <td class="border border-gray-300 px-3 py-2" x-text="record?.substance?.cas_number ?? ''"></td>
</tr>
<tr>
  <td class="border border-gray-300 px-3 py-2 font-medium text-gray-700">Substance Code</td>
  <td class="border border-gray-300 px-3 py-2" x-text="record?.substance?.prefixed_code ?? ''"></td>
  <td class="border border-gray-300 px-3 py-2" x-text="record?.substance?.prefixed_code ?? ''"></td>
  <td class="border border-gray-300 px-3 py-2" x-text="record?.substance?.prefixed_code ?? ''"></td>
</tr>