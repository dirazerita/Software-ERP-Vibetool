<ul class="list-disc space-y-1 pl-5 text-sm">@foreach ($items as $i)<li>{{ is_array($i) ? implode(': ', $i) : $i }}</li>@endforeach</ul>
