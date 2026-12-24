{{-- Popup konfirmasi pengganti confirm() bawaan browser. Dipakai form yang punya atribut data-konfirmasi="pesan". --}}
<dialog id="konfirmasi" class="m-auto w-[calc(100%-2rem)] max-w-sm rounded-2xl bg-white p-6 text-center shadow-xl backdrop:bg-slate-900/40" aria-labelledby="konfirmasi-judul" aria-describedby="konfirmasi-pesan">
    <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-amber-100 text-xl font-semibold text-amber-600" aria-hidden="true">?</span>
    <h2 id="konfirmasi-judul" class="mt-4 text-base font-semibold text-slate-900">Yakin dilanjutkan?</h2>
    <p id="konfirmasi-pesan" class="mt-1.5 text-sm text-slate-600"></p>
    <form method="dialog" class="mt-5 grid grid-cols-2 gap-2">
        <button value="batal" class="btn btn-ghost" autofocus>Batal</button>
        <button value="ya" class="btn btn-primary">Ya, lanjutkan</button>
    </form>
</dialog>
