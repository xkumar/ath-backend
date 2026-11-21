@php($record = $getRecord())
<iframe
    title="Email preview"
    sandbox=""
    srcdoc="{{ $record->body_html }}"
    style="width:100%;height:520px;border:1px solid rgb(228 228 231);border-radius:0.75rem;background:#f4f4f2"
></iframe>
