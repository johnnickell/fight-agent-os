"""Render the shared tooling CI selection and restore flow."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram('Shared tooling CI — existing implementation', filename=str(Path(__file__).with_suffix('')),
             show=False, direction='TB', graph_attr={'pad': '0.3', 'fontsize': '18', 'splines': 'polyline'},
             node_attr={'shape': 'box', 'style': 'rounded', 'fixedsize': 'false', 'fontsize': '13', 'labelloc': 'c'},
             edge_attr={'fontsize': '11'}):
    with Cluster('Official Agent OS repository over HTTPS'):
        selector = Node('tooling-kit-channels.json\nExact observed develop revision', nodeid='selector')
        release = Node('Immutable kit release\nTag, commit, digests and platform proof', nodeid='release')
    with Cluster('Caller workflow — exact action commit'):
        resolve = Node('setup.sh: resolve\nChannel or explicit kit override', nodeid='resolve')
        saved = Node('Original run artifact\nExact selection, not a store path', nodeid='saved')
        restore = Node('setup.sh: restore\nVerify original kit and requirements', nodeid='restore')
    private = Node('Private job store\ninstall-tooling --exact\nfight-tooling discover', nodeid='private')
    job = Node('Caller checks\nVerified launcher, pair and identities', nodeid='job')
    resolve >> Edge(label='1a. Read channel unless overridden', style='dotted') >> selector
    resolve >> Edge(label='1b. Verify release metadata', style='dotted') >> release
    resolve >> Edge(label='2. Caller saves selection', style='dotted') >> saved
    saved >> Edge(label='3. Supply original selection', style='dotted') >> restore
    restore >> Edge(label='4. Verify release and asset bytes', style='dotted') >> release
    restore >> Edge(label='5. Install and discover exact pair', style='dotted') >> private
    private >> Edge(label='6. Action returns runner-local outputs', style='dotted') >> job
    Node('Dotted arrow: runtime call or data handoff', nodeid='legend')
