@if($canSendForDispatch ?? false)
    <button type="button" class="btn shrink-0 bg-cyan-700 text-white hover:bg-cyan-800" @click="panel = 'dispatch'"><x-icon name="truck" class="h-4 w-4" /> Send for dispatch</button>
@endif
@if($leave['canGrant'] ?? false)
    <button type="button" class="btn shrink-0 bg-teal-600 text-white hover:bg-teal-700" @click="panel = 'grant'"><x-icon name="calendar" class="h-4 w-4" /> Grant leave</button>
@endif
<button type="button" class="btn-primary shrink-0" @click="panel = 'forward'"><x-icon name="send" class="h-4 w-4" /> Minute &amp; forward</button>
@if($canApprove || $approvalNeedsPrincipal)
    <button type="button" class="btn shrink-0 bg-brand-100 text-brand-900 hover:bg-brand-200" @click="panel = 'approve'"><x-icon name="check" class="h-4 w-4" /> Approve</button>
@endif
@if($earlier->isNotEmpty())
    <button type="button" class="btn-secondary shrink-0" @click="panel = 'return'">Return</button>
    <button type="button" class="btn-secondary shrink-0" @click="panel = 'clarify'">Ask clarification</button>
@endif
@if($canApprove)
    <button type="button" class="btn-secondary shrink-0 text-red-700" @click="panel = 'reject'">Reject</button>
@endif
<button type="button" class="btn-secondary shrink-0" @click="panel = 'note'">Noted</button>
<button type="button" class="btn-secondary shrink-0" @click="panel = 'close'">Close &amp; file</button>
