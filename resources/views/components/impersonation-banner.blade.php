@if (!empty($impersonation_active))
<div style="background: #FF6F00; color: white; text-align: center; padding: 8px 16px; font-size: 0.9rem; font-weight: 500; position: sticky; top: 0; z-index: 9999;">
    <i class="fas fa-user-shield me-2"></i>
    WidelyHR support is assisting you in this session.
    <form method="POST" action="/impersonation/end" style="display:inline; margin-left: 12px;">
        @csrf
        <button type="submit" style="background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.4); color: white; padding: 2px 12px; border-radius: 4px; font-size: 0.8rem; cursor: pointer;">
            End Session
        </button>
    </form>
</div>
@endif
