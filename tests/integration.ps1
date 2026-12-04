param(
    [string]$BaseUrl = 'http://127.0.0.1:8080',
    [string]$Mysql = 'C:\xampp\mysql\bin\mysql.exe'
)

$ErrorActionPreference = 'Stop'

foreach ($variable in @('TREVORA_DEMO_COMPANY_PASSWORD','TREVORA_DEMO_PUBLIC_PASSWORD','TREVORA_DEMO_ADMIN_PASSWORD')) {
    if (-not [Environment]::GetEnvironmentVariable($variable)) { throw "Set $variable for the disposable test database." }
}
$script:Passed = 0
$token = [DateTimeOffset]::UtcNow.ToUnixTimeMilliseconds().ToString()
$qaEmail = "qa_$token@example.test"
$qaPassword = 'Trevora-QA-454!'
$qaPrefix = "QA_$token"
$createdListingIds = [System.Collections.Generic.List[int]]::new()
$assetPath = ''
$assetId = 0
$noticeId = 0
$chatConversationId = 0
$qaReportIds = [System.Collections.Generic.List[int]]::new()
$qaTicketReferences = [System.Collections.Generic.List[string]]::new()
$student = $null

function Assert-That {
    param([bool]$Condition, [string]$Message)
    if (-not $Condition) { throw "ASSERTION FAILED: $Message" }
    $script:Passed++
    Write-Host "[PASS] $Message"
}

function Invoke-Json {
    param(
        [Microsoft.PowerShell.Commands.WebRequestSession]$Session,
        [string]$Method,
        [string]$Path,
        $Body = $null,
        [string]$Csrf = ''
    )
    $headers = @{ Accept = 'application/json' }
    if ($Csrf) { $headers['X-CSRF-Token'] = $Csrf }
    $parameters = @{
        Uri = "$BaseUrl/$Path"
        Method = $Method
        WebSession = $Session
        Headers = $headers
        SkipHttpErrorCheck = $true
    }
    if ($null -ne $Body) {
        $parameters.ContentType = 'application/json'
        $parameters.Body = $Body | ConvertTo-Json -Depth 10 -Compress
    }
    $response = Invoke-WebRequest @parameters
    $data = $null
    if ($response.Content) {
        try { $data = $response.Content | ConvertFrom-Json }
        catch { $data = [pscustomobject]@{ raw = $response.Content } }
    }
    [pscustomobject]@{ Status = [int]$response.StatusCode; Data = $data; Raw = $response.Content }
}

function New-Login {
    param([string]$Email, [string]$Password, [string]$Action = 'login')
    $session = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $seed = Invoke-Json $session 'GET' 'api/auth.php'
    Assert-That ($seed.Status -eq 200 -and $seed.Data.csrf) "CSRF session created for $Email"
    $login = Invoke-Json $session 'POST' 'api/auth.php' @{ action=$Action; email=$Email; password=$Password } $seed.Data.csrf
    Assert-That ($login.Status -eq 200) "$Email signed in"
    [pscustomobject]@{ Session=$session; Csrf=[string]$login.Data.csrf; User=$login.Data.user }
}

function New-Listing {
    param($Login, [string]$Module, [string]$Category, [string]$Title, [string]$Image = '', [int]$AssetId = 0)
    $response = Invoke-Json $Login.Session 'POST' 'api/listings.php' @{
        module=$Module; category=$Category; title=$Title; description="Automated integration test $qaPrefix";
        price='QA terms'; location='QA campus'; image=$Image; assetId=$AssetId
    } $Login.Csrf
    Assert-That ($response.Status -eq 201 -and [int]$response.Data.id -gt 0) "$Module listing published"
    $id = [int]$response.Data.id
    $createdListingIds.Add($id)
    $id
}

try {
    Assert-That (Test-Path -LiteralPath $Mysql) 'MySQL client is available'
    $health = Invoke-WebRequest -Uri "$BaseUrl/api/notices.php" -SkipHttpErrorCheck
    Assert-That ([int]$health.StatusCode -eq 200) 'Application and database are reachable'

    $anonymous = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $seed = Invoke-Json $anonymous 'GET' 'api/auth.php'
    $register = Invoke-Json $anonymous 'POST' 'api/auth.php' @{
        action='register'; role='student'; email=$qaEmail; password=$qaPassword;
        profile=@{ name="$qaPrefix Student"; phone='0771234455' }
    } $seed.Data.csrf
    Assert-That ($register.Status -eq 201 -and $register.Data.user.role -eq 'student') 'Temporary Student account registered'
    $student = [pscustomobject]@{ Session=$anonymous; Csrf=[string]$register.Data.csrf; User=$register.Data.user }

    $company = New-Login 'tcompany@example.test' $env:TREVORA_DEMO_COMPANY_PASSWORD
    $public = New-Login 'tpublic@example.test' $env:TREVORA_DEMO_PUBLIC_PASSWORD
    $admin = New-Login 'trevora@example.test' $env:TREVORA_DEMO_ADMIN_PASSWORD 'admin_login'

    $studentListing = New-Listing $student 'roommates' 'Looking for room' "$qaPrefix Student Roommate"
    $companyListing = New-Listing $company 'internships' 'Technology' "$qaPrefix Company Internship"
    $publicListing = New-Listing $public 'accommodation' 'Room' "$qaPrefix Public Accommodation"

    $studentReport = Invoke-Json $student.Session 'POST' 'api/reports.php' @{
        targetType='listing'; targetId=$companyListing; reason="$qaPrefix Student safety report";
        description="$qaPrefix report submitted by a Student account"; priority='normal'
    } $student.Csrf
    $qaReportIds.Add([int]$studentReport.Data.id)
    Assert-That ($studentReport.Status -eq 201 -and [int]$studentReport.Data.id -gt 0) 'Student safety report fixture created'
    $companyReport = Invoke-Json $company.Session 'POST' 'api/reports.php' @{
        targetType='listing'; targetId=$studentListing; reason="$qaPrefix Company safety report";
        description="$qaPrefix report submitted by a Company account"; priority='high'
    } $company.Csrf
    $qaReportIds.Add([int]$companyReport.Data.id)
    Assert-That ($companyReport.Status -eq 201 -and [int]$companyReport.Data.id -gt 0) 'Company safety report fixture created'

    $studentTicket = Invoke-Json $student.Session 'POST' 'api/support.php' @{
        action='create'; type='Technical issue'; subject="$qaPrefix Student support ticket";
        message="$qaPrefix support request submitted by a Student account"
    } $student.Csrf
    $qaTicketReferences.Add([string]$studentTicket.Data.reference)
    Assert-That ($studentTicket.Status -eq 201 -and [string]$studentTicket.Data.reference -like 'TVR-*') 'Student support ticket fixture created'
    $companyTicket = Invoke-Json $company.Session 'POST' 'api/support.php' @{
        action='create'; type='General question'; subject="$qaPrefix Company support ticket";
        message="$qaPrefix support request submitted by a Company account"
    } $company.Csrf
    $qaTicketReferences.Add([string]$companyTicket.Data.reference)
    Assert-That ($companyTicket.Status -eq 201 -and [string]$companyTicket.Data.reference -like 'TVR-*') 'Company support ticket fixture created'

    $studentReports = Invoke-Json $admin.Session 'GET' "api/admin.php?view=reports&q=$qaPrefix&status=submitted&role=student"
    Assert-That ($studentReports.Status -eq 200 -and $studentReports.Data.meta.role -eq 'student' -and @($studentReports.Data.reports).Count -eq 1 -and $studentReports.Data.reports[0].reason -like '*Student safety report') 'Admin Reports combines search, status, and Student role filters'
    $companyReports = Invoke-Json $admin.Session 'GET' "api/admin.php?view=reports&q=$qaPrefix&status=submitted&role=company"
    Assert-That ($companyReports.Status -eq 200 -and $companyReports.Data.meta.role -eq 'company' -and @($companyReports.Data.reports).Count -eq 1 -and $companyReports.Data.reports[0].reason -like '*Company safety report') 'Admin Reports returns only the selected reporter role'
    $allReports = Invoke-Json $admin.Session 'GET' "api/admin.php?view=reports&q=$qaPrefix&role=not-a-role"
    Assert-That ($allReports.Status -eq 200 -and $allReports.Data.meta.role -eq 'all' -and @($allReports.Data.reports).Count -eq 2) 'Admin Reports safely defaults an invalid role to all'

    $studentTickets = Invoke-Json $admin.Session 'GET' "api/admin.php?view=support&q=$qaPrefix&status=open&role=student"
    Assert-That ($studentTickets.Status -eq 200 -and $studentTickets.Data.meta.role -eq 'student' -and @($studentTickets.Data.tickets).Count -eq 1 -and $studentTickets.Data.tickets[0].role -eq 'student') 'Admin Support combines search, status, and Student role filters'
    $companyTickets = Invoke-Json $admin.Session 'GET' "api/admin.php?view=support&q=$qaPrefix&status=open&role=company"
    Assert-That ($companyTickets.Status -eq 200 -and $companyTickets.Data.meta.role -eq 'company' -and @($companyTickets.Data.tickets).Count -eq 1 -and $companyTickets.Data.tickets[0].role -eq 'company') 'Admin Support returns only the selected requester role'
    $allTickets = Invoke-Json $admin.Session 'GET' "api/admin.php?view=support&q=$qaPrefix&role=invalid"
    Assert-That ($allTickets.Status -eq 200 -and $allTickets.Data.meta.role -eq 'all' -and @($allTickets.Data.tickets).Count -eq 2) 'Admin Support safely defaults an invalid role to all'

    $ownerContact = Invoke-Json $student.Session 'GET' "api/listings.php?id=$companyListing&module=internships"
    Assert-That ($ownerContact.Status -eq 200 -and $ownerContact.Data.listing.owner -and $ownerContact.Data.listing.owner_email -and $ownerContact.Data.listing.owner_role -eq 'company') 'Listing detail exposes the signed-in member-safe owner contact payload'
    Assert-That ($ownerContact.Data.listing.owner_location -eq 'QA campus' -and $ownerContact.Data.listing.PSObject.Properties.Name -contains 'owner_phone') 'Listing detail returns a voluntary meeting area and explicit phone availability'

    $chatStart = Invoke-Json $student.Session 'POST' 'api/chat.php' @{
        action='start'; listingId=$companyListing; message="$qaPrefix Is this internship still open?"; clientToken="$qaPrefix-start"
    } $student.Csrf
    $chatConversationId = [int]$chatStart.Data.conversationId
    Assert-That ($chatStart.Status -eq 201 -and $chatConversationId -gt 0 -and $chatStart.Data.message.text -like "$qaPrefix*") 'Student can start a persistent listing conversation with an owner'

    $paginationChat = Invoke-Json $student.Session 'POST' 'api/chat.php' @{
        action='start'; listingId=$publicListing
    } $student.Csrf
    Assert-That ($paginationChat.Status -eq 201 -and [int]$paginationChat.Data.conversationId -gt 0) 'Student can create a second conversation for inbox pagination checks'
    $conversationPageOne = Invoke-Json $student.Session 'GET' "api/chat.php?q=$qaPrefix&limit=1&offset=0"
    Assert-That ($conversationPageOne.Status -eq 200 -and $conversationPageOne.Data.count -eq 1 -and $conversationPageOne.Data.total -eq 2 -and $conversationPageOne.Data.hasMore -and $conversationPageOne.Data.nextOffset -eq 1 -and $conversationPageOne.Data.PSObject.Properties.Name -contains 'unreadCount') 'Conversation inbox returns page count, accurate filtered total, next offset, and compatible unread count'
    $conversationPageTwo = Invoke-Json $student.Session 'GET' "api/chat.php?q=$qaPrefix&limit=1&offset=1"
    Assert-That ($conversationPageTwo.Status -eq 200 -and $conversationPageTwo.Data.count -eq 1 -and $conversationPageTwo.Data.total -eq 2 -and -not $conversationPageTwo.Data.hasMore -and $null -eq $conversationPageTwo.Data.nextOffset) 'Conversation inbox final page clears hasMore and nextOffset without changing the filtered total'

    $companyInbox = Invoke-Json $company.Session 'GET' "api/chat.php?q=$qaPrefix"
    Assert-That ($companyInbox.Status -eq 200 -and $companyInbox.Data.unreadCount -ge 1 -and @($companyInbox.Data.conversations).Count -eq 1) 'Owner inbox receives the listing conversation and unread count'
    $companyThread = Invoke-Json $company.Session 'GET' "api/chat.php?conversationId=$chatConversationId"
    Assert-That ($companyThread.Status -eq 200 -and @($companyThread.Data.messages).Count -eq 1 -and -not $companyThread.Data.messages[0].mine) 'Owner can open the complete conversation thread'
    $ownerRead = Invoke-Json $company.Session 'POST' 'api/chat.php' @{ action='mark_read'; conversationId=$chatConversationId } $company.Csrf
    Assert-That ($ownerRead.Status -eq 200 -and $ownerRead.Data.unreadCount -eq 0) 'Opening a thread can mark owner messages read idempotently'

    $reply = Invoke-Json $company.Session 'POST' 'api/chat.php' @{
        action='send'; conversationId=$chatConversationId; message="$qaPrefix Yes, applications are open."; clientToken="$qaPrefix-reply"
    } $company.Csrf
    Assert-That ($reply.Status -eq 201 -and $reply.Data.message.mine) 'Listing owner can reply through the persistent conversation'
    $studentInbox = Invoke-Json $student.Session 'GET' 'api/chat.php'
    Assert-That ($studentInbox.Status -eq 200 -and $studentInbox.Data.unreadCount -ge 1) 'Student receives an unread reply notification in Messages'
    $studentThread = Invoke-Json $student.Session 'GET' "api/chat.php?conversationId=$chatConversationId"
    Assert-That ($studentThread.Status -eq 200 -and @($studentThread.Data.messages).Count -eq 2) 'Student can read the full two-way message history'

    $studentMessageId = [int]$studentThread.Data.messages[0].id
    $deleteMessage = Invoke-Json $student.Session 'DELETE' 'api/chat.php' @{ action='delete_message'; conversationId=$chatConversationId; messageId=$studentMessageId } $student.Csrf
    Assert-That ($deleteMessage.Status -eq 200) 'Sender can soft-delete their own message'
    $deletedThread = Invoke-Json $company.Session 'GET' "api/chat.php?conversationId=$chatConversationId"
    Assert-That ($deletedThread.Data.messages[0].deleted -and $deletedThread.Data.messages[0].text -eq 'This message was removed.') 'Deleted messages keep a safe tombstone for both participants'
    $foreignDelete = Invoke-Json $student.Session 'DELETE' 'api/chat.php' @{ action='delete_message'; conversationId=$chatConversationId; messageId=[int]$reply.Data.message.id } $student.Csrf
    Assert-That ($foreignDelete.Status -eq 404) 'A member cannot delete the other participant message'
    $adminChat = Invoke-Json $admin.Session 'GET' 'api/chat.php'
    Assert-That ($adminChat.Status -eq 403) 'Administrator accounts cannot enter private member conversations'

    $analytics = Invoke-Json $admin.Session 'GET' 'api/admin.php?view=analytics&range=7&role=student'
    Assert-That ($analytics.Status -eq 200 -and $analytics.Data.meta.range -eq 7 -and $analytics.Data.meta.role -eq 'student') 'Analytics accepts validated period and role filters'
    Assert-That (@($analytics.Data.timeline).Count -eq 7 -and @($analytics.Data.content).Count -eq 8 -and @($analytics.Data.roles).Count -eq 3) 'Analytics returns dense dates and stable module and role categories'
    Assert-That ($analytics.Data.kpis.PSObject.Properties.Name -contains 'messages' -and $analytics.Data.kpis.PSObject.Properties.Name -contains 'interactions') 'Analytics includes database-backed message and interaction KPI contracts'
    $allRoleAnalytics = Invoke-Json $admin.Session 'GET' 'api/admin.php?view=analytics&range=7&role=all'
    Assert-That ($allRoleAnalytics.Data.kpis.messages.current -ge 1) 'Analytics counts current-period persistent messages across roles'
    $leaveChat = Invoke-Json $student.Session 'DELETE' 'api/chat.php' @{ action='leave'; conversationId=$chatConversationId } $student.Csrf
    Assert-That ($leaveChat.Status -eq 200) 'A participant can leave a conversation'
    $afterLeave = Invoke-Json $student.Session 'GET' 'api/chat.php'
    Assert-That (-not @($afterLeave.Data.conversations).Where({ [int]$_.id -eq $chatConversationId })) 'A left conversation is removed from that participant inbox'
    $reopenChat = Invoke-Json $student.Session 'POST' 'api/chat.php' @{ action='start'; listingId=$companyListing } $student.Csrf
    Assert-That ($reopenChat.Status -eq 200 -and -not $reopenChat.Data.created -and [int]$reopenChat.Data.conversationId -eq $chatConversationId) 'Contacting the owner again safely reopens the existing thread'

    $forbidden = Invoke-Json $company.Session 'GET' 'api/listings.php?module=marketplace'
    Assert-That ($forbidden.Status -eq 403) 'Company cannot access Student-only Marketplace'

    $imageFile = Join-Path (Split-Path $PSScriptRoot -Parent) 'assets\images\campus.jpg'
    $uploadResponse = Invoke-WebRequest -Uri "$BaseUrl/api/upload.php" -Method POST -WebSession $student.Session -Headers @{
        Accept='application/json'; 'X-CSRF-Token'=$student.Csrf
    } -Form @{ image=Get-Item -LiteralPath $imageFile; category='marketplace' } -SkipHttpErrorCheck
    $upload = $uploadResponse.Content | ConvertFrom-Json
    Assert-That ([int]$uploadResponse.StatusCode -eq 201 -and [int]$upload.assetId -gt 0) 'Verified media upload registered'
    $assetId = [int]$upload.assetId
    $assetPath = [string]$upload.url
    $imageListing = New-Listing $student 'marketplace' 'Books' "$qaPrefix Image Listing" $assetPath $assetId

    $content = Invoke-Json $admin.Session 'GET' "api/admin.php?view=content&q=$qaPrefix"
    Assert-That ($content.Status -eq 200 -and $content.Data.count -ge 4) 'Admin can see uploads from all three member roles'
    $roles = @($content.Data.content | ForEach-Object { $_.owner_role } | Sort-Object -Unique)
    Assert-That ($roles -contains 'student' -and $roles -contains 'company' -and $roles -contains 'public') 'Admin content identifies Student, Company, and Public uploaders'

    $userUpdate = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{
        action='user_update'; id=[int]$student.User.id; name="$qaPrefix Updated Student"; email=$qaEmail;
        phone='0771234455'; role='student'; organization='QA University'; reason='Automated QA profile correction'
    } $admin.Csrf
    Assert-That ($userUpdate.Status -eq 200) 'Admin can edit user details'

    $edit = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{
        action='listing_update'; id=$studentListing; module='roommates'; category='Shared apartment';
        title="$qaPrefix Edited Roommate"; description='Administrator-edited QA description'; price='QA terms';
        location='QA campus'; image=''; reason='Automated QA content edit'
    } $admin.Csrf
    Assert-That ($edit.Status -eq 200) 'Admin can edit member content'

    $hide = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{
        action='listing_status'; id=$studentListing; status='hidden'; reason='Automated QA moderation'
    } $admin.Csrf
    Assert-That ($hide.Status -eq 200) 'Admin can hide content'
    $memberRows = Invoke-Json $student.Session 'GET' 'api/listings.php?module=roommates'
    Assert-That (-not @($memberRows.Data.listings).Where({ [int]$_.id -eq $studentListing })) 'Hidden content is absent from member listings'
    $ownerBypass = Invoke-Json $student.Session 'PATCH' 'api/listings.php' @{ id=$studentListing; action='status'; status='active' } $student.Csrf
    Assert-That ($ownerBypass.Status -eq 423) 'Owner cannot reactivate admin-hidden content'
    $restore = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{ action='listing_status'; id=$studentListing; status='active'; reason='Automated QA restore' } $admin.Csrf
    Assert-That ($restore.Status -eq 200) 'Admin can restore hidden content'

    $quarantine = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{
        action='media_status'; id=$assetId; status='quarantined'; reason='Automated QA media review'
    } $admin.Csrf
    Assert-That ($quarantine.Status -eq 200) 'Admin can quarantine uploaded media'
    $directMedia = Invoke-WebRequest -Uri "$BaseUrl/$assetPath" -SkipHttpErrorCheck
    Assert-That ([int]$directMedia.StatusCode -eq 404) 'Quarantined media is no longer publicly retrievable'
    $protectedMedia = Invoke-WebRequest -Uri "$BaseUrl/api/admin_media.php?id=$assetId" -WebSession $admin.Session -SkipHttpErrorCheck
    Assert-That ([int]$protectedMedia.StatusCode -eq 200 -and ([string]$protectedMedia.Headers.'Content-Type').StartsWith('image/')) 'Admin can securely preview quarantined media'
    $mediaRestore = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{ action='media_status'; id=$assetId; status='active'; reason='Automated QA restore' } $admin.Csrf
    Assert-That ($mediaRestore.Status -eq 200) 'Admin can restore media'
    $listingRestore = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{ action='listing_status'; id=$imageListing; status='active'; reason='Automated QA restore' } $admin.Csrf
    Assert-That ($listingRestore.Status -eq 200) 'Admin can restore listing after media review'

    $deleteContent = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{
        action='listing_status'; id=$imageListing; status='deleted'; reason='Automated QA trash test'
    } $admin.Csrf
    Assert-That ($deleteContent.Status -eq 200) 'Admin can soft-delete content and secure its media'
    $trash = Invoke-Json $admin.Session 'GET' "api/admin.php?view=content&id=$imageListing&status=deleted"
    Assert-That ($trash.Status -eq 200 -and $trash.Data.content[0].status -eq 'deleted') 'Deleted content remains visible in Admin Trash'
    $restoreDeleted = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{ action='listing_status'; id=$imageListing; status='active'; reason='Automated QA trash restore' } $admin.Csrf
    Assert-That ($restoreDeleted.Status -eq 200) 'Admin can restore deleted content and media'

    $future = (Get-Date).AddHours(2)
    $noticeSave = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{
        action='notice_save'; id=0; title="$qaPrefix Future Notice"; message='This scheduled QA notice must not appear early.';
        type='System Update'; priority='Normal'; publishedAt=$future.ToString('yyyy-MM-dd HH:mm:ss');
        expiresAt=$future.AddHours(2).ToString('yyyy-MM-dd HH:mm:ss'); active=$true; pinned=$false
    } $admin.Csrf
    $noticeId = [int]$noticeSave.Data.id
    Assert-That ($noticeSave.Status -eq 200 -and $noticeId -gt 0) 'Admin can create a scheduled opening notice'
    $opening = Invoke-Json ([Microsoft.PowerShell.Commands.WebRequestSession]::new()) 'GET' 'api/notices.php'
    Assert-That ($opening.Data.notice.title -ne "$qaPrefix Future Notice") 'Future notice does not publish before its schedule'
    $noticeDelete = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{
        action='notice_delete'; id=$noticeId; reason='Automated QA notice cleanup'
    } $admin.Csrf
    Assert-That ($noticeDelete.Status -eq 200) 'Admin can delete an opening notice with an audit reason'
    $noticeId = 0

    $suspend = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{
        action='user_status'; id=[int]$student.User.id; status='suspended'; reason='Automated QA session-revocation test'
    } $admin.Csrf
    Assert-That ($suspend.Status -eq 200) 'Admin can suspend a member and hide active uploads'
    $revoked = Invoke-Json $student.Session 'GET' 'api/profile.php'
    Assert-That ($revoked.Status -eq 403) 'Suspended user existing session is revoked immediately'
    $reactivate = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{
        action='user_status'; id=[int]$student.User.id; status='active'; reason='Automated QA cleanup'
    } $admin.Csrf
    Assert-That ($reactivate.Status -eq 200) 'Admin can reactivate a suspended member'

    $dashboard = Invoke-Json $admin.Session 'GET' 'api/admin.php?view=dashboard'
    Assert-That ($dashboard.Status -eq 200 -and $dashboard.Data.stats.student_content -ge 1 -and $dashboard.Data.stats.company_content -ge 1 -and $dashboard.Data.stats.public_content -ge 1) 'Dashboard reports role-based content totals'
    $media = Invoke-Json $admin.Session 'GET' "api/admin.php?view=media&q=$assetId"
    Assert-That ($media.Status -eq 200 -and $media.Data.count -eq 1) 'Admin Media search returns registered asset metadata'

    $badCsrf = Invoke-Json $admin.Session 'POST' 'api/admin.php' @{ action='setting_update'; key='upload_limit_mb'; value='5' } 'invalid-token'
    Assert-That ($badCsrf.Status -eq 419) 'Admin mutations reject invalid CSRF tokens'

    Write-Host "`nIntegration checks passed: $script:Passed"
}
finally {
    if ($noticeId -gt 0) {
        try {
            $cleanupAdmin = New-Login 'trevora@example.test' $env:TREVORA_DEMO_ADMIN_PASSWORD 'admin_login'
            $null = Invoke-Json $cleanupAdmin.Session 'POST' 'api/admin.php' @{ action='notice_delete'; id=$noticeId; reason='Automated QA emergency cleanup' } $cleanupAdmin.Csrf
        } catch {}
    }

    $ids = @($createdListingIds | ForEach-Object { [int]$_ })
    $idList = if ($ids.Count) { $ids -join ',' } else { '0' }
    $reportIds = @($qaReportIds | ForEach-Object { [int]$_ })
    $reportIdList = if ($reportIds.Count) { $reportIds -join ',' } else { '0' }
    $ticketReferences = @($qaTicketReferences | ForEach-Object { "'$_'" })
    $ticketReferenceList = if ($ticketReferences.Count) { $ticketReferences -join ',' } else { "''" }
    $ticketActivityDescriptions = @($qaTicketReferences | ForEach-Object { "'Submitted support request $_.'" })
    $ticketActivityDescriptionList = if ($ticketActivityDescriptions.Count) { $ticketActivityDescriptions -join ',' } else { "''" }
    $qaUserId = if ($student -and $student.User) { [int]$student.User.id } else { 0 }
    $cleanupSql = @"
USE trevora_db;
DELETE FROM notifications WHERE (related_module='reports' AND related_id IN ($reportIdList)) OR (related_module='support' AND related_id IN ($ticketReferenceList));
DELETE FROM activity_logs WHERE (related_module='reports' AND related_id IN ($reportIdList)) OR description IN ($ticketActivityDescriptionList);
DELETE FROM reports WHERE id IN ($reportIdList);
DELETE FROM support_tickets WHERE reference_code IN ($ticketReferenceList);
DELETE FROM notifications WHERE related_id IN ($idList) AND related_module IN ('admin-content','marketplace','roommates','internships','accommodation');
DELETE FROM notifications WHERE related_module='messages' AND (related_id='$chatConversationId' OR related_id IN (SELECT CAST(id AS CHAR) FROM chat_conversations WHERE listing_id IN ($idList)));
DELETE FROM activity_logs WHERE (related_id IN ($idList) AND related_module IN ('marketplace','roommates','internships','accommodation')) OR (related_module='messages' AND (related_id='$chatConversationId' OR related_id IN (SELECT CAST(id AS CHAR) FROM chat_conversations WHERE listing_id IN ($idList))));
DELETE FROM admin_audit_logs WHERE (target_type='listing' AND target_id IN ($idList)) OR (target_type='upload_asset' AND target_id='$assetId') OR (target_type='user' AND target_id='$qaUserId') OR (target_type='notice' AND metadata_json LIKE '%$qaPrefix%');
DELETE FROM listings WHERE id IN ($idList);
DELETE FROM users WHERE email='$qaEmail';
"@
    try { $null = & $Mysql -u root -e $cleanupSql } catch { Write-Warning "Database cleanup failed: $($_.Exception.Message)" }

    if ($assetPath -match '^uploads/([a-z0-9_-]+)/([a-f0-9]{32}\.(jpg|png|webp))$') {
        $projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
        $publicRoot = [IO.Path]::GetFullPath((Join-Path $projectRoot 'uploads'))
        $publicFile = [IO.Path]::GetFullPath((Join-Path $projectRoot ($assetPath -replace '/', [IO.Path]::DirectorySeparatorChar)))
        $privateRoot = [IO.Path]::GetFullPath((Join-Path (Split-Path $projectRoot -Parent) 'trevora-private-uploads'))
        $privateFile = [IO.Path]::GetFullPath((Join-Path $privateRoot "$($Matches[1])\$($Matches[2])"))
        if ($publicFile.StartsWith($publicRoot,[StringComparison]::OrdinalIgnoreCase) -and (Test-Path -LiteralPath $publicFile)) { Remove-Item -LiteralPath $publicFile -Force }
        if ($privateFile.StartsWith($privateRoot,[StringComparison]::OrdinalIgnoreCase) -and (Test-Path -LiteralPath $privateFile)) { Remove-Item -LiteralPath $privateFile -Force }
    }
}
