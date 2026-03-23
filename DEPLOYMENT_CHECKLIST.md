# Novas Dating Dating Deployment Checklist

## 1. Security

- Use HTTPS for all endpoints
- Set strong JWT_SECRET and keep it private
- Validate and sanitize all user inputs
- Restrict CORS to your domain
- Enable error logging (data/error.log)
- Use secure password hashing (bcrypt)

## 2. Environment Configuration

- Set all sensitive config via environment variables
- Do not commit secrets to version control

## 3. Database

- Run add_indexes.sql to optimize performance
- Regularly backup Novas.db
- Monitor for suspicious activity (check error.log)

## 4. File Permissions

- uploads/, data/, and database/ should not be world-writable
- Prevent direct access to uploads/ except via API

## 5. Code Quality

- All API files have robust error handling
- Input validation is enforced
- Fake user detection is enabled
- Admins can review flagged accounts

## 6. Documentation

- README.md and PRODUCTION.md are up to date
- API endpoints are documented in each PHP file

## 7. Deployment

- Use a reliable web server (Apache/Nginx)
- Configure PHP for production (display_errors=Off, error_reporting=E_ALL)
- Set up automated backups
- Monitor server health and logs

## 8. Testing

- Test all endpoints for expected and edge cases
- Review logs for errors and suspicious activity

---

Your project is now ready for real-world deployment. Follow this checklist for a secure, robust, and maintainable production launch.
