<div class="modal-dialog" role="document">
  <div class="modal-content">
  <div class="modal-header bcg-green">
        <h3 class="modal-title text-white display-inline font-bold" id="exampleModalLabel">VIEW DETAILS</h3>
      </div>
    <div class="modal-body">
      <form id="faq_update_form">
        <div class="form-group row">
          <label for="recipient-name" class="col-md-3 col-sm-3 col-xs-3 control-label">Number of Technology</label>
          <div class="col-md-9 col-sm-9 col-xs-9">
            <span class="word-break">{{$rec->NoOfTechnology ?? '-'}}</span>
          </div>
        </div>
        <div class="form-group row">
          <label for="message-text" class="col-md-3 col-sm-3 col-xs-3 control-label">Reason</label>
          <div class="col-md-9 col-sm-9 col-xs-9">
            <span class="word-break">@for($i=0;$i<count(json_decode($rec->Reason))-1;$i++) {{ json_decode($rec->Reason)[$i].', ' }} @endfor {{ json_decode($rec->Reason)[count(json_decode($rec->Reason))-1] }}</span>
          </div>
        </div>
        <div class="form-group row">
          <label for="message-text" class="col-md-3 col-sm-3 col-xs-3 control-label">Description</label>
          <div class="col-md-9 col-sm-9 col-xs-9">
            <span class="word-break">{{$rec->Description ?? '-'}}</span>
          </div>
        </div>
        <div class="form-group row">
          <label for="message-text" class="col-md-3 col-sm-3 col-xs-3 control-label">ReplacePlatform</label>
          <div class="col-md-9 col-sm-9 col-xs-9">
            <span class="word-break">{{ $rec->ReplacePlatform ?? '-' }}</span>
          </div>
        </div>
      </form>
    </div>
    <div class="modal-footer center">
      <button type="button" class="btn btn-danger" data-dismiss="modal">Close</button>
    </div>
  </div>

</div>
