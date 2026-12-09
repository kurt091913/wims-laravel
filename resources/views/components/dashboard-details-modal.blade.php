<div class="modal fade" id="dashboardDetailsModal" tabindex="-1" aria-labelledby="dashboardDetailsModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title fs-5" id="dashboardDetailsModalTitle">Dashboard details</h2>
                    <p class="small text-muted mb-0" id="dashboardDetailsModalDescription"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="dashboard-detail-value" id="dashboardDetailsModalValue"></div>
                <dl class="row mb-0 dashboard-detail-list" id="dashboardDetailsModalList"></dl>
                <div class="table-responsive mt-3 d-none" id="dashboardDetailsModalTableWrap">
                    <table class="table table-sm align-middle mb-0">
                        <thead id="dashboardDetailsModalTableHead"></thead>
                        <tbody id="dashboardDetailsModalTableBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><x-button-icon name="close" />Close</button>
            </div>
        </div>
    </div>
</div>
