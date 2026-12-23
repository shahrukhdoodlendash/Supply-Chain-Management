<div class="modal fade" id="scmConfirmModal" tabindex="-1" aria-labelledby="scmConfirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-2 px-3">
                <h6 class="modal-title fw-semibold mb-0" id="scmConfirmTitle">Confirm Action</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-3 py-3">
                <p class="small text-muted mb-0" id="scmConfirmMessage">Are you sure you want to proceed?</p>
            </div>
            <div class="modal-footer border-top py-2 px-3">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" id="scmConfirmForm" action="">
                    @csrf
                    <input type="hidden" name="_method" id="scmConfirmMethod" value="DELETE">
                    <button type="submit" class="btn btn-sm btn-danger" id="scmConfirmSubmit">Confirm</button>
                </form>
            </div>
        </div>
    </div>
</div>
