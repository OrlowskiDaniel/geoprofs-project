using System.Collections.Generic;
using System.Text.Json.Serialization;

namespace GeoProfs.Desktop.Models
{
    public class DepartmentLeavesResponse
    {
        [JsonPropertyName("departmentSize")]
        public int DepartmentSize { get; set; }

        [JsonPropertyName("leaves")]
        public List<LeaveRequest> Leaves { get; set; } = new();
    }
}
