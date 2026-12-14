using GeoProfs.Desktop.Models;
using System;
using System.Collections.Generic;
using System.IO;
using System.Net.Http;
using System.Net.Http.Headers;
using System.Net.Http.Json;
using System.Text;
using System.Text.Json;
using System.Threading.Tasks;
using System.Windows.Xps;


namespace GeoProfs.Desktop.Services
{
    /// <summary>
    /// Handles all communication between the WPF application
    /// and the Laravel API
    /// </summary>
    public class GeoProfsApiClient : IGeoProfsApiClient
    {
        private readonly HttpClient _http;

        private readonly JsonSerializerOptions _jsonOptions = new()
        {
            PropertyNameCaseInsensitive = true
        };

        public GeoProfsApiClient()
        {
            _http = new HttpClient
            {
                // php artisan serve default
                // load from config later
                BaseAddress = new Uri("http://127.0.0.1:8000/api/")
            };

            _http.DefaultRequestHeaders.Accept.Add(
                new MediaTypeWithQualityHeaderValue("application/json")
            );
        }

        /// <summary>
        /// Logs the user into Laravel
        /// POST /api/login
        /// </summary>
        public async Task<LoginResponse> LoginAsync(
            string email,
            string password)
        {
            var loginRequest = new LoginRequest
            {
                Email = email,
                Password = password
            };

            // Serialize what is being sent
            var json = JsonSerializer.Serialize(
                loginRequest,
                _jsonOptions
            );

            using var content = new StringContent(
                json,
                Encoding.UTF8,
                "application/json"
            );

            using var response = await _http.PostAsync(
                "login",
                content
            );

            var responseBody =
                await response.Content.ReadAsStringAsync();

            // If Laravel rejects the request include the response body in the exception
            if (!response.IsSuccessStatusCode)
            {
                throw new ApiException(
                    $"Login failed ({(int)response.StatusCode}): {responseBody}",
                    (int)response.StatusCode
                );
            }

            var result = JsonSerializer.Deserialize<LoginResponse>(
                responseBody,
                _jsonOptions
            );

            if (result == null)
            {
                throw new ApiException(
                    $"Login response was empty or invalid. Response: {responseBody}",
                    (int)response.StatusCode
                );
            }

            if (string.IsNullOrWhiteSpace(result.Token))
            {
                throw new ApiException(
                    $"Login succeeded but Laravel did not return a token. Response: {responseBody}",
                    (int)response.StatusCode
                );
            }

            // Save Laravel Sanctum token
            _http.DefaultRequestHeaders.Authorization =
                new AuthenticationHeaderValue(
                    "Bearer",
                    result.Token
                );

            return result;
        }

        /// <summary>
        /// Gets pending leave requests for the manager's department.
        /// GET /api/manager/leave-requests
        /// </summary>
        public async Task<List<LeaveRequest>> GetPendingApprovalsAsync()
        {
            using var response = await _http.GetAsync(
                "manager/leave-requests"
            );

            await EnsureSuccessAsync(response);

            var result =
                await response.Content.ReadFromJsonAsync<List<LeaveRequest>>(
                    _jsonOptions
                );

            return result ?? new List<LeaveRequest>();
        }

        public async Task<DepartmentLeavesResponse> GetDepartmentLeavesAsync()
        {
            using var response = await _http.GetAsync("departmentLeaves");
            await EnsureSuccessAsync(response);

            var result = await response.Content.ReadFromJsonAsync<DepartmentLeavesResponse>(_jsonOptions);
            return result ?? throw new ApiException(
                "Department leave response was empty or invalid.",
                (int)response.StatusCode
            );
        }

        public async Task<List<LeaveRequestType>> GetLeaveTypesAsync()
        {
            using var response = await _http.GetAsync("leave-types");
            await EnsureSuccessAsync(response);

            var result = await response.Content.ReadFromJsonAsync<List<LeaveRequestType>>(_jsonOptions);
            return result ?? throw new ApiException(
                "Leave type response was empty or invalid.",
                (int)response.StatusCode
            );
        }

        // Configure these IDs to match your leave_statuses table.
        private const int ApprovedStatusId = 0;
        private const int RejectedStatusId = 0;


        /// <summary>
        /// Approves a leave request
        /// POST /api/approvals/{id}/approve
        /// </summary>
        public async Task ApproveAsync(int id)
        {
            using var response = await _http.PutAsJsonAsync(
                $"leave-requests/{id}",
                new
                {
                    status = "Goedgekeurd"
                });

            await EnsureSuccessAsync(response);
        }

        public async Task<StaffingPlanningResponse> GetPlanningAsync(DateTime date, DateTime? dateEnd = null)
        {
            var query =
                $"manager/planning?date={Uri.EscapeDataString(date.ToString("yyyy-MM-dd"))}";

            if (dateEnd.HasValue)
            {
                query +=
                    $"&date_end={Uri.EscapeDataString(dateEnd.Value.ToString("yyyy-MM-dd"))}";
            }

            using var response = await _http.GetAsync(query);

            await EnsureSuccessAsync(response);

            var result =
                await response.Content.ReadFromJsonAsync<StaffingPlanningResponse>(
                    _jsonOptions);

            if (result == null)
            {
                throw new ApiException(
                    "Planning response was empty or invalid.", 0);
            }

            return result;
        }


        /// <summary>
        /// Rejects a leave request
        /// POST /api/approvals/{id}/reject
        /// </summary>
        public async Task RejectAsync(int id, string reason)
        {
            using var response = await _http.PutAsJsonAsync(
                $"leave-requests/{id}",
                new
                {
                    status = "Afgekeurd",
                    rejection_reason = reason
                });

            await EnsureSuccessAsync(response);
        }

        private async Task UpdateLeaveStatusAsync(int id, int statusId, string? rejectionReason)
        {
            if (statusId <= 0)
            {
                throw new ApiException(
                    "Configure the approved and rejected status IDs first.",
                    0
                );
            }

            using var response = await _http.PutAsJsonAsync(
                $"leave-requests/{id}",
                new
                {
                    status_id = statusId,
                    rejection_reason = rejectionReason
                }
            );

            await EnsureSuccessAsync(response);
        }

        public async Task<List<Notification>> GetManagerNotificationsAsync()
        {
            using var response = await _http.GetAsync("manager/notifications");
            await EnsureSuccessAsync(response);

            var result = await response.Content.ReadFromJsonAsync<List<Notification>>(_jsonOptions);
            return result ?? new List<Notification>();
        }

        public async Task<Notification> MarkNotificationAsReadAsync(int id)
        {
            using var response = await _http.PutAsJsonAsync(
                $"notifications/{id}/read",
                new { }
            );
            await EnsureSuccessAsync(response);

            var result = await response.Content.ReadFromJsonAsync<Notification>(_jsonOptions);
            return result ?? throw new ApiException(
                "Mark-as-read response was empty or invalid.",
                (int)response.StatusCode
            );
        }


        private static async Task EnsureSuccessAsync(
            HttpResponseMessage response)
        {
            if (response.IsSuccessStatusCode)
                return;

            var responseBody =
                await response.Content.ReadAsStringAsync();

            ApiErrorBody? body = null;

            try
            {
                body = JsonSerializer.Deserialize<ApiErrorBody>(
                    responseBody,
                    new JsonSerializerOptions
                    {
                        PropertyNameCaseInsensitive = true
                    }
                );
            }
            catch
            {
                // Response was not JSON
            }

            throw new ApiException(
                body?.Message ??
                $"Request failed with status {(int)response.StatusCode}. Response: {responseBody}",
                (int)response.StatusCode,
                body?.Errors
            );
        }

        public async Task<(byte[] Content, string? FileName)> ExportManagerDataAsync(string format, string period)
        {
            // Input validation
            if (format is not ("csv" or "json" or "xml"))
                throw new ArgumentOutOfRangeException(nameof(format), "Format must be csv, json or xml.");

            if (period is not ("month" or "year"))
                throw new ArgumentOutOfRangeException(nameof(period), "Period must be month or year.");

            // Build the relative URL
            // Values are URL-encoded so they are always safe in the query string
            var query = $"manager/export?format={Uri.EscapeDataString(format)}&period={Uri.EscapeDataString(period)}";

            // 'using' disposes the request once the method finishes
            using var request = new HttpRequestMessage(HttpMethod.Get, query);

            // Tell server which types this client accepts
            // The 'format' query parameter is what actually picks the output these headers just keep the server from rejecting the request (406 Not Acceptable)
            request.Headers.Accept.Add(new MediaTypeWithQualityHeaderValue("application/xml"));

            request.Headers.Accept.Add(new MediaTypeWithQualityHeaderValue("text/csv"));

            request.Headers.Accept.Add(new MediaTypeWithQualityHeaderValue("application/json"));

            // Send the request EnsureSuccessAsync throws if the status code is not a success
            using var response = await _http.SendAsync(request);
            await EnsureSuccessAsync(response);

            // Read the body as raw bytes so any format (text or binary) comes back unchanged
            var content = await response.Content.ReadAsByteArrayAsync();

            // Take the server suggested file name from the Content-Disposition header
            // Use FileNameStar (filename*=, supports non-ASCII names) first then the plain FileName
            string? fileName = response.Content.Headers.ContentDisposition?.FileNameStar ?? response.Content.Headers.ContentDisposition?.FileName;

            if (!string.IsNullOrWhiteSpace(fileName))
                // Remove the surrounding quotes then keep only the file name part
                // This drops any directory parts so a value like "../../x.csv" can't point outside the target folder
                fileName = Path.GetFileName(fileName.Trim('"'));

            return (content, fileName);
        }

        private class ApiErrorBody
        {
            public string? Message { get; set; }
            public Dictionary<string, string[]>? Errors { get; set; }
        }
    }
}
