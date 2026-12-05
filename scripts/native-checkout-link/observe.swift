import CryptoKit
import Darwin
import Foundation

private enum Refused: Error { case observation }

private func json(_ fields: [Any]) throws -> Data {
    try JSONSerialization.data(withJSONObject: fields)
}

private func hex<T: Sequence>(_ bytes: T) -> String where T.Element == UInt8 {
    bytes.map { String(format: "%02x", $0) }.joined()
}

private func matches(_ value: String, _ pattern: String) -> Bool {
    value.range(of: pattern, options: .regularExpression) != nil
}

private func line(_ handle: FileHandle, limit: Int) throws -> Data {
    var result = Data()
    while result.count < limit, let byte = try handle.read(upToCount: 1), !byte.isEmpty {
        if byte.first == 10 { return result }
        result.append(byte)
    }
    throw Refused.observation
}

private func prepare() throws {
    let args = Array(CommandLine.arguments.dropFirst())
    let uuid = #"\A[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}\z"#
    let revision = #"\A[0-9a-f]{32}\z"#
    guard args.count == 8, args.prefix(3).allSatisfy({ matches($0, uuid) }),
          matches(args[3], #"\Aroot:[a-z][a-z0-9-]{0,31}\z"#),
          matches(args[4], revision), matches(args[5], revision),
          matches(args[6], #"\A/[ -~]+\z"#), matches(args[7], #"\A[^/][ -~]*\z"#) else {
        throw Refused.observation
    }
    let root = args[6]
    let relative = args[7]
    let worktree = root + "/" + relative
    let common = worktree + "/.git"
    guard let secrets = try JSONSerialization.jsonObject(with: line(.standardInput, limit: 8192)) as? [String],
          secrets.count == 2, matches(secrets[0], #"\A[A-Za-z0-9_.-]{1,4096}\z"#),
          let seed = Data(base64Encoded: secrets[1]), seed.count == 32 else {
        throw Refused.observation
    }
    let key = try Curve25519.Signing.PrivateKey(rawRepresentation: seed)
    let request = Pipe()
    let reply = Pipe()
    let console = Process()
    console.executableURL = URL(fileURLWithPath: FileManager.default.currentDirectoryPath + "/bin/console")
    console.arguments = ["checkout-link:phase"]
    console.standardInput = request
    console.standardOutput = reply
    console.standardError = FileHandle.nullDevice
    try console.run()
    defer { try? request.fileHandleForWriting.close() }
    guard let opening = try JSONSerialization.jsonObject(with: line(reply.fileHandleForReading, limit: 1024))
        as? [String: String], let challenge = opening["challenge"],
        matches(challenge, #"\A[0-9a-f]{64}\z"#), let operation = opening["observation_operation_id"],
        matches(operation, uuid) else { throw Refused.observation }

    var observed = fight_primary_observation()
    var remotes = [CChar](repeating: 0, count: 16384)
    let capacity = UInt32(remotes.count)
    guard fight_observe_primary_checkout(root, relative, &observed, &remotes, capacity) else {
        throw Refused.observation
    }
    let sources = try remotes.withUnsafeBytes { raw in
        let fields = raw.prefix(Int(observed.remote_bytes)).split(separator: 0)
        guard fields.count.isMultiple(of: 3) else { throw Refused.observation }
        return try stride(from: 0, to: fields.count, by: 3).map { i in
            guard let name = String(bytes: fields[i], encoding: .ascii),
                  matches(name, #"\A[A-Za-z0-9._/-]{1,128}\z"#),
                  let kind = String(bytes: fields[i + 1], encoding: .ascii),
                  let url = String(bytes: fields[i + 2], encoding: .ascii),
                  matches(url, #"\A(?:https://[A-Za-z0-9.-]+(?::[0-9]+)?/|ssh://[A-Za-z0-9._-]+@[A-Za-z0-9.-]+(?::[0-9]+)?/|[A-Za-z0-9._-]+@[A-Za-z0-9.-]+:)[A-Za-z0-9._~/-]+\z"#)
            else { throw Refused.observation }
            return [name, kind, url]
        }
    }
    let objects = withUnsafeBytes(of: &observed.objects) { String(decoding: $0.prefix(64), as: UTF8.self) }
    let preimage = withUnsafeBytes(of: &observed.preimage) { String(decoding: $0.prefix(64), as: UTF8.self) }
    let facts: [Any] = [args[4], args[5], root, [observed.device, observed.inode, observed.birth],
                        worktree, common, common, objects, preimage, observed.detached ? "detached" : "branch",
                        [String](), [String](), sources]
    let subject: [Any] = ["observe", args[0], args[1], args[2], operation, 1, args[3], args[4]]
    let proof = try json(["fight-checkout-link-console-v2", challenge,
                          subject + [hex(SHA256.hash(data: try json(facts)))],
                          hex(SHA256.hash(data: Data(secrets[0].utf8))), args[5]])
    let frame = try json(subject + [secrets[0], hex(try key.signature(for: proof)), facts])
    guard frame.count < 32768 else { throw Refused.observation }
    // Print the original ID before submission. On reply loss, look up this ID over HTTPS; do not prepare again.
    try FileHandle.standardOutput.write(contentsOf: Data("operation_id: \(operation)\n".utf8))
    try request.fileHandleForWriting.write(contentsOf: frame + Data([10]))
    try request.fileHandleForWriting.close()
    guard let response = try JSONSerialization.jsonObject(with: line(reply.fileHandleForReading, limit: 1024))
        as? [String: String], response["status"] == "prepared", response["operation_id"] == operation else {
        throw Refused.observation
    }
    console.waitUntilExit()
    guard console.terminationStatus == 0 else { throw Refused.observation }
    print("prepared")
}

signal(SIGPIPE, SIG_IGN)
do {
    try prepare()
} catch {
    FileHandle.standardError.write(Data("Native checkout preparation not acknowledged. If an operation ID was printed, inspect that ID before retrying.\n".utf8))
    exit(1)
}
