<tr x-bind:class="row.type === 'header' ? 'bg-gray-50' : (row.isOdd ? 'bg-gray-50' : '')">
  <!-- Section Header -->
  <template x-if="row.type === 'header'">
      <td colspan="4" 
          class="border border-gray-300 px-3 py-2 font-semibold text-center text-gray-800 bg-lime-100"
          x-text="row.title">
      </td>
  </template>

  <!-- Data Row Cells -->
  <template x-if="row.type === 'data'">
      <td class="border border-gray-300 px-3 py-2 font-medium text-gray-700">
          @if($isSuperAdmin)
              <div>
                  <div class="font-semibold" x-text="row.key"></div>
                  <div class="text-xs text-gray-500">
                      ID: <span x-text="row.columnId ?? ''"></span>
                  </div>
              </div>
          @else
              <span x-text="row.key"></span>
          @endif
      </td>
  </template>

  <template x-if="row.type === 'data'">
      <td class="border border-gray-300 px-3 py-2">
          <template x-if="row.originalFile">
              <span>
                  <template x-if="row.originalFile.url"><a :href="row.originalFile.url" target="_blank" class="link-lime-text" x-text="row.originalFile.name"></a></template>
                  <template x-if="!row.originalFile.url"><span x-text="row.originalFile.name"></span></template>
              </span>
          </template>
          <template x-if="!row.originalFile"><span x-text="row.original ?? ''"></span></template>
      </td>
  </template>

  <template x-if="row.type === 'data'">
      <td class="border border-gray-300 px-3 py-2">
          <template x-if="row.harmonisedFile">
              <span>
                  <template x-if="row.harmonisedFile.url"><a :href="row.harmonisedFile.url" target="_blank" class="link-lime-text" x-text="row.harmonisedFile.name"></a></template>
                  <template x-if="!row.harmonisedFile.url"><span x-text="row.harmonisedFile.name"></span></template>
              </span>
          </template>
          <template x-if="!row.harmonisedFile"><span x-text="row.harmonised ?? ''"></span></template>
      </td>
  </template>

  <template x-if="row.type === 'data'">
      <td class="border border-gray-300 px-3 py-2">
          <!-- Editable Fields -->
          <template x-if="row.isEditable && row.inputType !== 'file'">
              <div>
                  <!-- Text Input -->
                  <template x-if="row.inputType === 'text'">
                      <input type="text" 
                             x-model="row.final"
                             @input="updateField(row.id, $event.target.value)"
                             class="w-full px-2 py-1 border border-gray-300 rounded-sm focus:outline-hidden focus:ring-2 focus:ring-lime-500"
                             placeholder="Enter text">
                  </template>

                  <!-- Numeric Input -->
                  <template x-if="row.inputType === 'numeric'">
                      <input type="number" 
                             step="any"
                             x-model="row.final"
                             @input="updateField(row.id, $event.target.value)"
                             class="w-full px-2 py-1 border border-gray-300 rounded-sm focus:outline-hidden focus:ring-2 focus:ring-lime-500"
                             placeholder="Enter number">
                  </template>

                  <!-- Dropdown -->
                  <template x-if="row.inputType === 'dropdown'">
                      <select x-model="row.final"
                              @change="updateField(row.id, $event.target.value)"
                              class="w-full px-2 py-1 border border-gray-300 rounded-sm focus:outline-hidden focus:ring-2 focus:ring-lime-500">
                          <option value="">Select option</option>
                          <template x-for="(option, index) in row.dropdownOptions" :key="`${row.key}-${index}-${option}`">
                              <option x-bind:value="option" 
                                      x-text="option"
                                      x-bind:selected="row.final === option">
                              </option>
                          </template>
                      </select>
                  </template>
              </div>
          </template>

          <!-- Non-Editable Fields -->
          <template x-if="!(row.isEditable && row.inputType !== 'file')">
              <span>
                  <template x-if="row.finalFile && row.finalFile.url"><a :href="row.finalFile.url" target="_blank" class="link-lime-text" x-text="row.finalFile.name"></a></template>
                  <template x-if="row.finalFile && !row.finalFile.url"><span x-text="row.finalFile.name"></span></template>
                  <template x-if="!row.finalFile"><span x-text="row.final ?? ''"></span></template>
              </span>
          </template>
      </td>
  </template>
</tr>