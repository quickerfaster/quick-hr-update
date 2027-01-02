{{--
    Override for the library's placeholder qf-core::system.accounts view.

    The library's System catch-all route (/{module}/{view}/{id?}) is registered
    before the app's web routes, so /system/accounts is handled by the catch-all
    and resolves qf-core::system.accounts. This override renders the real
    client-accounts list (with Login-as actions) instead of the placeholder.
--}}
@include('system.accounts')
