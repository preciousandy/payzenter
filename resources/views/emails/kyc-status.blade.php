<!DOCTYPE html>
<html>

  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>KYC Verification {{ $status === 'approved' ? 'Approved' : 'Rejected' }}</title>
    <style>
      body {
        font-family: Arial, sans-serif;
        line-height: 1.6;
        color: #1f2937;
        background-color: #f3f4f6;
        margin: 0;
        padding: 20px 0;
      }

      .container {
        max-width: 600px;
        margin: 0 auto;
        background: #ffffff;
        border-radius: 10px;
        overflow: hidden;
        border: 1px solid #e5e7eb;
      }

      .header {
        background: #111827;
        color: #ffffff;
        padding: 24px 20px;
        text-align: center;
      }

      .header h1 {
        margin: 0;
        font-size: 22px;
        letter-spacing: 0.3px;
      }

      .content {
        padding: 28px 24px;
      }

      .badge {
        display: inline-block;
        padding: 6px 14px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 16px;
      }

      .badge-approved {
        background: #dcfce7;
        color: #166534;
      }

      .badge-rejected {
        background: #fee2e2;
        color: #991b1b;
      }

      .alert-success {
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        color: #166534;
        padding: 16px;
        border-radius: 8px;
        margin: 18px 0;
      }

      .alert-danger {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #991b1b;
        padding: 16px;
        border-radius: 8px;
        margin: 18px 0;
      }

      .button {
        background: #2563eb;
        color: #ffffff !important;
        padding: 12px 26px;
        text-decoration: none;
        border-radius: 6px;
        display: inline-block;
        font-weight: bold;
        margin: 20px 0 8px;
      }

      .footer {
        background: #f9fafb;
        padding: 18px 20px;
        text-align: center;
        font-size: 12px;
        color: #6b7280;
        border-top: 1px solid #e5e7eb;
      }
    </style>
  </head>

  <body>
    <div class="container">
      <div class="header">
        <h1>{{ config('app.name') }}</h1>
      </div>

      <div class="content">
        @if ($status === 'approved')
          <span class="badge badge-approved">KYC Approved</span>
          <h2 style="margin-top: 0;">Your KYC Verification Has Been Approved</h2>

          <p>Hello {{ $user->first_name ?: $user->name }},</p>

          <div class="alert-success">
            <p style="margin: 0;"><strong>Congratulations!</strong> Your KYC verification on {{ config('app.name') }} has been reviewed and approved.</p>
          </div>

          <p>Your account is now fully verified and you can enjoy uninterrupted access to all {{ config('app.name') }} features, including:</p>
          <ul>
            <li>Collecting customer payments and virtual account funding</li>
            <li>Withdrawing funds to your settlement bank account</li>
            <li>Generating payment links and using live API keys</li>
          </ul>

          <div style="text-align: center;">
            <a href="{{ url('/home') }}" class="button">Go to Dashboard</a>
          </div>
        @else
          <span class="badge badge-rejected">KYC Rejected</span>
          <h2 style="margin-top: 0;">Action Required: Your KYC Verification Was Rejected</h2>

          <p>Hello {{ $user->first_name ?: $user->name }},</p>

          <p>We reviewed your recent KYC submission on {{ config('app.name') }}, and unfortunately we were unable to approve it at this time.</p>

          <div class="alert-danger">
            <p style="margin: 0 0 6px;"><strong>Reason for Rejection:</strong></p>
            <p style="margin: 0;">{{ $reason !== '' ? $reason : 'Submitted documents did not meet our verification requirements.' }}</p>
          </div>

          <p>Please review the reason above, update your information or upload clearer supporting documents, and resubmit your verification.</p>

          <div style="text-align: center;">
            <a href="{{ url('/onboarding') }}" class="button">Resubmit KYC</a>
          </div>
        @endif

        <p style="margin-top: 22px;">If you have any questions or need assistance, please reach out to our support team.</p>
      </div>

      <div class="footer">
        <p style="margin: 0;">Thanks,<br>The {{ config('app.name') }} Team</p>
        <p style="margin: 8px 0 0;">&copy; {{ now()->year }} {{ config('app.name') }}. All rights reserved.</p>
      </div>
    </div>
  </body>

</html>

