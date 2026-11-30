<x-app-layout>
  <x-slot name="header">
    @include('sars.header')
  </x-slot>
  
  
  <div class="py-4">
    <div class="max-w-6xl mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">
          
          <!-- Title -->
          <x-module-title>
            NORMAN SCORE Database - SARS-CoV-2 in sewage (SC2S)
          </x-module-title>
          
          <!-- Description -->
          <div class="mb-4">
            <img src="{{ asset('images/databases/sars.png') }}"
                 alt="NORMAN SCORE Database - SARS-CoV-2 in sewage (SC2S)"
                 class="float-left mr-6 mb-4 pt-2 w-48 md:w-64">
          <p class="text-gray-700 leading-relaxed mb-4">
            Since the outbreak of the Covid19 pandemic, wastewater research groups around the world have collecting influent wastewater samples to test for the presence of SARS-CoV-2 viral RNA. This time-critical activity is particularly challenging as many laboratories are still lock-down, reagents in short supply and, with no standard sampling protocol, Analytical Method or quality assurance/quality control procedures, samples are currently collected and analysed for viral RNA using a variety of methodologies. One approach to reducing uncertainty in developing national and international data sets is to develop a common protocol for sample collection, storage, extraction, analysis and data sharing which research groups can opt to use as – or alongside – their own protocols to support the development of an international comparable data set.          </p>
          <p class="text-gray-700 leading-relaxed mb-4">
            This voluntary initiative - developed as an opportunity for researchers to contribute to international efforts to tackle the Covid19 pandemic - is open to all and self-funded (i.e. at laboratories own cost).
          </p>
          <p class="text-gray-700 leading-relaxed mb-4">
            Results submitted using the reporting template will be stored within the NORMAN Database System (open access).
          </p>
          <p class="text-gray-700 leading-relaxed mb-4">
            The SC2S database is designed to allow:
          </p>
          <ul class="list-disc list-inside text-gray-700 mb-4">
            <li>Access to the latest information on SARS-CoV-2 in sewage across Europe and internationally
            </li>
            <li>Identification of gaps in data relating to geographical areas and/or epidemiological data
            </li>
          </ul>
             <div class="clear-both"></div>
          </div>

          
          <!-- Subheading -->
          <h2 class="text-lg font-bold text-gray-800 mb-2">
            How to submit data
          </h2>
          <hr class="border-t-2 border-lime-500 mb-4">
          
          <p class="text-gray-700 leading-relaxed mb-4">
            For information and conditions for the inclusion of your data in the NORMAN SCORE SC2S database, please contact Lian Lundy (L.Lundy@ltu.se) and Sara Castiglioni (sara.castiglioni@marionegri.it).</strong>.
          </p>
          <p class="text-gray-700 leading-relaxed mb-4">
            To include data into the NORMAN SCORE SC2S database, please use the DATA COLLECTION TEMPLATES (DCT) which can be downloaded at <a href="{{ route('empodat.templates', ['code' => 'sars']) }}" class="link-lime-text">{{ route('empodat.templates', ['code' => 'sars']) }}</a>.
          </p>
          <p class="text-gray-700 leading-relaxed mb-4">
            The completed DCTs should be sent to the NORMAN SC2S Database Team: Popi Karaolia karaolia.parthenopi@ucy.ac.cy with copy to Martina Oswaldova oswaldova@ei.sk, for further processing and upload to the web-database.
          </p>
          
          
          
        </div>
        
        
      </div>
    </div>
  </div>
  
</x-app-layout>