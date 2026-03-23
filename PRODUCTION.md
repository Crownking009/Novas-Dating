# Novas Dating Dating Production Setup

## Environment Variables

Set these in your hosting environment:

- SITE_NAME
- SITE_URL
- JWT_SECRET
- JWT_EXPIRE
- DB_PATH
- UPLOAD_PATH
- MAX_PHOTOS
- MAX_FILE_MB
- MAX_PHOTO_SIZE
- ALLOWED_PHOTO_TYPES
- APP_VERSION
- APP_NAME

## Error Logging

- Errors are logged to `data/error.log`.
- Review logs regularly for suspicious activity.

## Security

- All sensitive config is now environment-based.
- Input validation and error logging are enforced.
- CORS is restricted to your domain.

## Deployment

- Use HTTPS for all endpoints.
- Set proper file/folder permissions.
- Regularly backup your database.

## Documentation

- Backend API endpoints are documented in each PHP file.
- See README.md for usage and setup.

## Performance

- Database queries are optimized.
- Add indexes to `swipes`, `blocks`, and `users` tables for best performance.

## No frontend changes were made.
