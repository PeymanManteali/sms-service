### sms-service
##### add iranian sms providers to your laravel app
***
### Usage
Run this commands

```
 composer require peyman-manteali/laravel-sms-service
```
```
 php artisan migrate
```

### Providers
Supported methods: `kavenegar`, `sms0098`, `sms_ir`, `farazsms`.

#### Faraz SMS
Official Faraz SMS provider (`https://farazsms.com`). REST API base URL: `https://api.farazsms.com`. Documentation: `https://docs.farazsms.com`.

Store a `sms_providers` row with `method` = `farazsms` and `params`:

```
{
  "api-key": "YOUR_API_KEY",
  "line-number": "YOUR_LINE_NUMBER",
  "template-id": "YOUR_PATTERN_CODE"
}
```

- Text SMS uses `POST https://api.farazsms.com/ws/v1/sms/simple`.
- OTP SMS uses `POST https://api.farazsms.com/ws/v1/sms/pattern` with `template-id` as the pattern `code`.
- Requests send `Api-Key`, `Content-Type: application/json`, and `Accept: application/json`.

